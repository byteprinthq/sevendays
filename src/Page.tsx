import { PageHeading, ServerContentBlock, Spinner, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, type ComponentType } from 'react';
import { useAddress } from './address';
import { Now } from './Changing';
import { Mods } from './Mods';
import { Moon } from './Moon';
import { Overview } from './Overview';
import { Players } from './Players';
import { Settings } from './Settings';
import { useWords } from './words';
import { Worlds } from './Worlds';

export type Go = (part: string, instead?: boolean) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, settings: Settings, players: Players, worlds: Worlds, mods: Mods, moon: Moon };

export default function Page() {
    const { t, silent, dir } = useWords();
    const list = useServerPermission('file.read');
    const content = useServerPermission('file.read-content');
    const reads = list && content;
    const settings = useServerPermission('ext.sevendays.settings');
    const players = useServerPermission('ext.sevendays.players');
    const worlds = useServerPermission('ext.sevendays.worlds');
    const mods = useServerPermission('ext.sevendays.mods');
    const restart = useServerPermission('ext.sevendays.restart');
    const open = ['overview', reads && settings && 'settings', players && 'players', reads && worlds && 'worlds', reads && mods && 'mods', restart && 'moon'].filter((one) => typeof one === 'string');
    const [chosen, go] = useAddress();
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`sevend-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part, silent]);

    // On a slow panel the words take a while. The sign says that something comes.
    if (silent) return <div className='sevend-waiting'><Spinner /></div>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='sevend-page'>
                <PageHeading title={t('title')} description={t('about')} />
                <div role='tablist' data-game-parts aria-label={t('title')} className='sevend-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`sevend-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='sevend-part'
                            tabIndex={part === one ? 0 : -1}
                            className='sevend-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next, true);
                                document.getElementById(`sevend-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <Now />
                <div role='tabpanel' id='sevend-part' aria-labelledby={`sevend-tab-${part}`} key={part} className='sevend-part'>
                    <Part go={go} />
                </div>
            </div>
        </ServerContentBlock>
    );
}
