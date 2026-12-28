import { Alert, Button, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Answer, type People, type Player } from './api';
import { Say } from './Overview';
import { Answered, Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { exactly, listed, useWords } from './words';

type Act = 'kick' | 'ban' | 'unban' | 'invite' | 'uninvite' | 'admin' | 'unadmin' | 'whisper' | 'teleport' | 'give';
type Doing = { act: Act; id: string; name: string; from?: Player };
const ACCOUNT = /^(?:Steam|EOS|XBL|PSN|EGS)_[0-9A-Za-z]{4,64}$/;
const ITEM = /^[A-Za-z][A-Za-z0-9_:]{0,79}$/;
const LENGTHS = ['hour', 'day', 'week', 'month', 'year', 'ever'];
const EXTRA: Act[] = ['whisper', 'teleport', 'give'];

export function Players() {
    const { t, locale, problem } = useWords();
    const admins = useServerPermission('ext.sevendays.admins');
    const cheats = useServerPermission('ext.sevendays.cheats');
    const writes = useServerPermission('file.update');
    const query = useRead<People>('players', 'players', { every: 30_000 });
    const [doing, setDoing] = useState<Doing | null>(null);
    const [text, setText] = useState('');
    const [length, setLength] = useState('day');
    const [level, setLevel] = useState('0');
    const [spot, setSpot] = useState(['0', '-1', '0']);
    const [item, setItem] = useState('');
    const [count, setCount] = useState('1');
    const [typed, setTyped] = useState('');
    const [called, setCalled] = useState('');
    const [search, setSearch] = useState('');
    const [said, setSaid] = useState<Answer | null>(null);
    const [undo, setUndo] = useState(false);
    const running = query.data?.state === 'running';
    // Not every version has these commands. The game is asked only when somebody wants one.
    const asks = doing !== null && EXTRA.includes(doing.act);
    const offers = useRead<{ offers: { what: Act; command: string | null }[] }>('offers', 'players/offers', { enabled: asks && running });
    const act = useChange((api) => api.send<Answer>('post', 'players', { act: doing!.act, id: doing!.id, name: doing!.name, text, ...(doing!.act === 'ban' ? { length } : {}), ...(doing!.act === 'admin' ? { level: Number(level) } : {}), ...(doing!.act === 'teleport' ? { to: spot.map(Number) } : {}), ...(doing!.act === 'give' ? { item, count: Number(count) } : {}) }), (data) => {
        setSaid(data.answer.length ? data : null);
        toast.success(t(data.doubt ? 'answer.look' : running ? 'answer.sent' : 'saved'));
        setDoing(null);
        setTyped('');
        setCalled('');
    });
    const back = useChange<unknown, string>((api, id) => api.send('post', 'players/undo', { id }), () => { toast.success(t('saved')); setUndo(false); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const off = data.state === 'offline';
    // With the server on the game changes its lists itself; off, this page writes the file.
    const acts = running ? data.speaks : off && writes && data.trouble === null && data.reads;
    const ask = (next: Doing) => {
        act.reset();
        setText('');
        next.from?.at && setSpot(next.from.at.map(String));
        setDoing(next);
    };
    const id = /^\d{17}$/.test(typed.trim()) ? `Steam_${typed.trim()}` : typed.trim();
    const good = ACCOUNT.test(id);
    const wanted = search.trim().toLocaleLowerCase();
    const here = new Set(data.players?.flatMap((one) => [one.account, one.cross]));
    const known = data.known.filter((one) => !here.has(one.id) && (!wanted || `${one.name} ${one.id}`.toLocaleLowerCase().includes(wanted)));
    const missing = asks && offers.data ? offers.data.offers.find((one) => one.what === doing.act)?.command === null : false;
    const whole = (one: string, least: number, most: number) => /^-?\d+$/.test(one) && Number(one) >= least && Number(one) <= most;
    const bad = doing?.act === 'whisper' ? !text.trim() : doing?.act === 'teleport' ? !spot.every((one) => whole(one, -20000, 20000)) : doing?.act === 'give' ? !ITEM.test(item) || !whole(count, 1, 10000) : doing?.act === 'admin' ? !whole(level, 0, 1000) : false;
    const nobody = <Quiet>{t('players.none_listed')}</Quiet>;
    const until = (one?: string) => (one && !Number.isNaN(Date.parse(`${one.replace(' ', 'T')}Z`)) ? exactly(`${one.replace(' ', 'T')}Z`, locale) : one);
    return (
        <div className='sevend-stack'>
            {said && (
                <div className='sevend-now'>
                    <div className='sevend-grow'><Answered label={t('answer.title')} lines={said.answer} /></div>
                    <Button isSecondary color='grey' className='sevend-text' onClick={() => setSaid(null)}>{t('job.close')}</Button>
                </div>
            )}
            <Card title={t('players.here')}>
                {!running ? <Quiet>{t('overview.off')}</Quiet> : !data.speaks ? <Quiet>{t('players.no_console')}</Quiet> : data.players === null ? <><Quiet>{t('players.no_answer')}</Quiet><Answered label={t('answer.unread')} lines={data.raw} /></> : data.players.length === 0 ? <Quiet>{t('overview.nobody')}</Quiet> : (
                    <ul className='sevend-rows'>
                        {data.players.map((one) => {
                            const name = one.name || String(one.id);
                            const account = one.account ?? one.cross;
                            return (
                                <Row key={one.id} title={<Name>{name}</Name>} about={listed([one.level !== null && t('players.level', { count: one.level }), one.health !== null && t('players.health', { count: one.health }), one.zombies !== null && t('players.zombies', { count: one.zombies }), one.deaths !== null && t('players.deaths', { count: one.deaths }), one.ping !== null && t('players.ping', { count: one.ping })].filter((each) => typeof each === 'string'), locale)}>
                                    <Small onClick={() => ask({ act: 'whisper', id: String(one.id), name })}>{t('players.whisper')}</Small>
                                    {cheats && <Small onClick={() => ask({ act: 'teleport', id: String(one.id), name, from: one })}>{t('players.teleport')}</Small>}
                                    {cheats && <Small onClick={() => ask({ act: 'give', id: String(one.id), name })}>{t('players.give')}</Small>}
                                    <Small onClick={() => ask({ act: 'kick', id: String(one.id), name })}>{t('players.kick')}</Small>
                                    {account && <Small onClick={() => ask({ act: 'ban', id: account, name })}>{t('players.ban')}</Small>}
                                </Row>
                            );
                        })}
                    </ul>
                )}
                {running && data.speaks && <Say />}
            </Card>

            {!data.reads ? <Quiet>{t('overview.no_files')}</Quiet> : (
                <>
                    {data.trouble === 'missing' && <Quiet>{t('players.no_file')}</Quiet>}
                    {data.trouble === 'broken' && <Alert type='warning'>{t('checks.people_broken')}</Alert>}
                    <Card title={t('players.add')}>
                        <Quiet>{t(off ? 'players.add_off' : 'players.add_about')}</Quiet>
                        <div className='sevend-pairs'>
                            <Line id='sevend-account' label={t('players.account')} help={t('players.account_about')}>
                                <Input id='sevend-account' dir='ltr' maxLength={90} placeholder='Steam_76561190000000000' value={typed} onChange={(event) => setTyped(event.target.value)} />
                            </Line>
                            <Line id='sevend-called' label={t('players.name')} help={t('players.name_about')}>
                                <Input id='sevend-called' dir='auto' maxLength={100} value={called} onChange={(event) => setCalled(event.target.value)} />
                            </Line>
                        </div>
                        <div className='sevend-row'>
                            <Small disabled={!good || !acts} onClick={() => ask({ act: 'invite', id, name: called })}>{t('players.invite')}</Small>
                            <Small disabled={!good || !acts} onClick={() => ask({ act: 'ban', id, name: called })}>{t('players.ban')}</Small>
                            {admins && <Small disabled={!good || !acts} onClick={() => ask({ act: 'admin', id, name: called })}>{t('players.admin')}</Small>}
                        </div>
                    </Card>
                    <Card title={t('players.admins')}>
                        <Quiet>{t('players.admins_about')}</Quiet>
                        {data.admins.length === 0 ? nobody : (
                            <ul className='sevend-rows'>
                                {data.admins.map((one) => (
                                    <Row key={one.id} title={one.name ? <Name>{one.name}</Name> : <bdi dir='ltr'>{one.id}</bdi>} about={listed([t('players.power', { count: one.level ?? 0 }), one.id], locale)}>
                                        {admins && acts && <Small onClick={() => { setLevel(String(one.level ?? 0)); ask({ act: 'admin', id: one.id, name: one.name }); }}>{t('players.level_change')}</Small>}
                                        {admins && acts && <Small onClick={() => ask({ act: 'unadmin', id: one.id, name: one.name })}>{t('players.unadmin')}</Small>}
                                    </Row>
                                ))}
                            </ul>
                        )}
                    </Card>
                    <Card title={t('players.invited')}>
                        <Quiet>{t('players.invited_about')}</Quiet>
                        {data.invited.length === 0 ? nobody : (
                            <ul className='sevend-rows'>
                                {data.invited.map((one) => <Row key={one.id} title={one.name ? <Name>{one.name}</Name> : <bdi dir='ltr'>{one.id}</bdi>} about={<bdi dir='ltr'>{one.id}</bdi>}>{acts && <Small onClick={() => ask({ act: 'uninvite', id: one.id, name: one.name })}>{t('players.uninvite')}</Small>}</Row>)}
                            </ul>
                        )}
                    </Card>
                    <Card title={t('players.bans')}>
                        {data.bans.length === 0 ? <Quiet>{t('players.bans_none')}</Quiet> : (
                            <ul className='sevend-rows'>
                                {data.bans.map((one) => <Row key={one.id} title={one.name ? <Name>{one.name}</Name> : <bdi dir='ltr'>{one.id}</bdi>} about={listed([...(one.until ? [t('players.until', { time: until(one.until) ?? '' })] : []), ...(one.reason ? [one.reason] : []), one.id], locale)}>{acts && <Small onClick={() => ask({ act: 'unban', id: one.id, name: one.name })}>{t('players.unban')}</Small>}</Row>)}
                            </ul>
                        )}
                    </Card>
                    {data.known.some((one) => !here.has(one.id)) && (
                        <Card title={t('players.before')}>
                            {data.known.length > 8 && <Input type='search' aria-label={t('players.search')} placeholder={t('players.search')} value={search} onChange={(event) => setSearch(event.target.value)} />}
                            <ul className='sevend-rows'>
                                {known.slice(0, 100).map((one) => (
                                    <Row key={one.id} title={<Name>{one.name || one.id}</Name>} about={listed([...(one.last ? [one.last] : []), one.id], locale)}>
                                        {acts && <Small onClick={() => ask({ act: 'invite', id: one.id, name: one.name })}>{t('players.invite')}</Small>}
                                        {acts && <Small onClick={() => ask({ act: 'ban', id: one.id, name: one.name })}>{t('players.ban')}</Small>}
                                        {acts && admins && <Small onClick={() => ask({ act: 'admin', id: one.id, name: one.name })}>{t('players.admin')}</Small>}
                                    </Row>
                                ))}
                            </ul>
                        </Card>
                    )}
                    {data.before[0] && admins && writes && (
                        <Card title={t('players.undo')}>
                            <Quiet>{t('players.undo_about', { time: exactly(data.before[0].at, locale) })}</Quiet>
                            {off ? <Button isSecondary color='grey' className='sevend-text' onClick={() => setUndo(true)}>{t('settings.back_go')}</Button> : <Quiet>{t('stops.must_be_off')}</Quiet>}
                        </Card>
                    )}
                </>
            )}

            <Ask open={undo} title={t('players.undo')} go={t('settings.back_go')} pending={back.isPending} error={back.error} onClose={() => setUndo(false)} onGo={() => back.mutate(data.before[0]!.id)}>
                <p>{t('players.undo_ask')}</p>
            </Ask>
            <Ask open={doing !== null} title={doing ? t(`players.${doing.act}_ask`, { name: doing.name || doing.id }) : ''} go={doing ? t(`players.${doing.act}`) : ''} danger={doing?.act === 'ban' || doing?.act === 'kick'} pending={act.isPending} error={act.error} disabled={bad || (asks && !offers.data) || missing} onClose={() => setDoing(null)} onGo={() => act.mutate()}>
                {doing && <Quiet>{t(`players.${doing.act}_about`)}</Quiet>}
                {asks && !offers.data && !offers.error && <Quiet>{t('players.asking')}</Quiet>}
                {asks && !!offers.error && <p role='alert' className='sevend-wrong'>{problem(offers.error)}</p>}
                {missing && <p role='alert' className='sevend-wrong'>{t('stops.not_offered')}</p>}
                {doing?.act === 'ban' && <Line id='sevend-length' label={t('players.how_long')}><Select id='sevend-length' value={length} onChange={(value) => setLength(String(value))} options={LENGTHS.map((one) => ({ value: one, label: t(`players.length_${one}`) }))} /></Line>}
                {doing?.act === 'admin' && <Line id='sevend-level' label={t('players.level_word')} help={t('players.level_about')}><Input id='sevend-level' type='number' dir='ltr' min={0} max={1000} value={level} onChange={(event) => setLevel(event.target.value)} /></Line>}
                {doing?.act === 'teleport' && (
                    <div className='sevend-pairs'>
                        {['east', 'height', 'north'].map((one, n) => <Line key={one} id={`sevend-${one}`} label={t(`players.${one}`)}><Input id={`sevend-${one}`} type='number' dir='ltr' value={spot[n]} onChange={(event) => setSpot(spot.map((old, at) => (at === n ? event.target.value : old)))} /></Line>)}
                    </div>
                )}
                {doing?.act === 'give' && (
                    <div className='sevend-pairs'>
                        <Line id='sevend-item' label={t('players.item')} help={t('players.item_about')}><Input id='sevend-item' dir='ltr' maxLength={80} value={item} onChange={(event) => setItem(event.target.value)} /></Line>
                        <Line id='sevend-count' label={t('players.count')}><Input id='sevend-count' type='number' dir='ltr' min={1} max={10000} value={count} onChange={(event) => setCount(event.target.value)} /></Line>
                    </div>
                )}
                {doing && ['kick', 'ban', 'whisper'].includes(doing.act) && <Line id='sevend-reason' label={t(doing.act === 'whisper' ? 'players.words' : 'players.reason')}><Input id='sevend-reason' dir='auto' maxLength={200} value={text} onChange={(event) => setText(event.target.value)} /></Line>}
            </Ask>
        </div>
    );
}
