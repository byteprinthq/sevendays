"""A pretended 7 Days to Die server: the console commands, serverconfig.xml, serveradmin.xml and saved games, as guides and logs of others show them.

It is not the game and holds nothing of it. /clock ("12 14 35" or "silent"), /people (lines of "id|name|account") and /missing (commands it does not
know) tell it what to pretend; /told.txt holds every line it was told.
"""
import os
import re
import shlex
import sys
import time
import xml.etree.ElementTree as tree

HOME = '.local/share/7DaysToDie'
start = time.time()


def out(text):
    print(text, flush=True)


def log(text):
    out(time.strftime('%Y-%m-%dT%H:%M:%S') + ' %.3f INF %s' % (time.time() - start, text))


def read(path, other=''):
    try:
        with open(path, encoding='utf-8') as file:
            return file.read()
    except OSError:
        return other


def write(path, text):
    os.makedirs(os.path.dirname(path) or '.', exist_ok=True)
    with open(path, 'w', encoding='utf-8') as file:
        file.write(text)


values = {one.get('name'): one.get('value') for one in tree.parse('serverconfig.xml').getroot().iter('property')}
for word in sys.argv[1:]:
    match = re.match(r'-(\w+)=(.*)$', word)
    if match and match[1] in values:
        values[match[1]] = match[2]
world = values['GameWorld']
if world == 'RWG':
    world = 'Random ' + values['WorldGenSeed']
    write('%s/GeneratedWorlds/%s/map_info.xml' % (HOME, world), '<MapInfo/>')
    write('%s/GeneratedWorlds/%s/dtm.raw' % (HOME, world), 'x' * 5000)
save = '%s/Saves/%s/%s' % (HOME, world, values['GameName'])
if not os.path.isfile(save + '/main.ttw'):
    write(save + '/main.ttw', 'a new game')
    write(save + '/Region/r.0.0.7rg', 'region' * 500)
    write(save + '/Player/EOS_0002aaaa.ttp', 'person')
    write(save + '/players.xml', '<persistentplayerdata><player platform="EOS" userid="0002aaaa" nativeplatform="Steam" nativeuserid="76561190000000001" playername="Früher &amp; da" lastlogin="2026-12-20 10:00" /></persistentplayerdata>')
ADMINS = HOME + '/Saves/serveradmin.xml'
if not os.path.isfile(ADMINS):
    write(ADMINS, '<?xml version="1.0" encoding="UTF-8"?>\n<adminTools>\n\t<!-- a word of the makers -->\n\t<users>\n\t</users>\n\t<whitelist>\n\t</whitelist>\n\t<blacklist>\n\t</blacklist>\n\t<commands>\n\t\t<permission cmd="dm" permission_level="0" />\n\t</commands>\n</adminTools>\n')
write('booted.txt', '%s/%s mods=%s password=%s' % (world, values['GameName'], ','.join(sorted(os.listdir('Mods'))) if os.path.isdir('Mods') else '', 'yes' if values.get('ServerPassword') else 'no'))
log('Version: V 9.9 (b1)')
log('StartGame done')

HELP = ['lp', 'gettime', 'version', 'say', 'saveworld', 'shutdown', 'kick', 'ban', 'whitelist', 'admin', 'sayplayer', 'teleportplayer', 'give']


def lists(kind, words):
    """admin, whitelist and ban change the file, as the game does."""
    page = tree.parse(ADMINS, tree.XMLParser(target=tree.TreeBuilder(insert_comments=True)))
    root = page.getroot()
    section = root.find({'admin': 'users', 'whitelist': 'whitelist', 'ban': 'blacklist'}[kind])
    platform, number = words[2].split('_', 1)
    for one in list(section):
        if one.get('userid') == number:
            section.remove(one)
    if words[1] == 'add':
        row = {'platform': platform, 'userid': number}
        if kind == 'admin':
            row['permission_level'] = words[3]
        if kind == 'ban':
            row['unbandate'] = '2027-01-01 00:00:00'
            row['reason'] = words[5] if len(words) > 5 else ''
        tree.SubElement(section, 'blacklisted' if kind == 'ban' else 'user', row)
    page.write(ADMINS, encoding='utf-8', xml_declaration=True)
    out('%s %s' % (words[2], 'added' if words[1] == 'add' else 'removed'))


for line in sys.stdin:
    line = line.strip()
    if not line:
        continue
    with open('told.txt', 'a', encoding='utf-8') as file:
        file.write(line + '\n')
    try:
        words = shlex.split(line)
    except ValueError:
        out('*** ERROR: quotes')
        continue
    command = words[0]
    log("Executing command '%s' by Telnet from 127.0.0.1:1" % line)
    missing = read('missing').split()
    people = [one.split('|') for one in read('people').split('\n') if one.count('|') == 2]
    if command in missing or command not in HELP + ['help']:
        out("*** ERROR: unknown command '%s'" % command)
    elif command == 'help':
        out("*** ERROR: unknown command '%s'" % words[1] if words[1] in missing or words[1] not in HELP else '*** Command: %s ***\nDescription:\n  %s something' % (words[1], words[1]))
    elif command == 'lp':
        for n, (number, name, account) in enumerate(people):
            out('%d. id=%s, %s, pos=(%s.4, 61.0, -20.6), rot=(0.0, 1.0, 0.0), remote=True, health=88, deaths=2, zombies=31, players=0, score=5, level=12, pltfmid=%s, crossid=EOS_0002bbbb, ip=203.0.113.9, ping=31' % (n, number, name, 100 + n, account))
        out('Total of %d in the game' % len(people))
    elif command == 'gettime':
        clock = read('clock', '3 8 5').split()
        if clock != ['silent']:
            out('Day %s, %02d:%02d' % (clock[0], int(clock[1]), int(clock[2])))
    elif command == 'version':
        out('Game version: V 9.9 (b1) Compatibility Version: V 9.9')
    elif command == 'saveworld':
        write(save + '/main.ttw', 'saved %f' % time.time())
        out('World saved')
    elif command == 'shutdown':
        log('Shutdown')
        write(save + '/main.ttw', 'closed %f' % time.time())
        break
    elif command in ('admin', 'whitelist', 'ban'):
        lists(command, words)
    elif command in ('kick', 'sayplayer', 'teleportplayer', 'give'):
        found = [one for one in people if one[0] == words[1]]
        out('%s: %s' % (command, found[0][1]) if found else "Playername or entity ID not found.")
log('Bye')
