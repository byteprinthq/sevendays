import { Button, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Worlds as Data } from './api';
import { Change } from './Changing';
import { Ask, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, size, useWords } from './words';

type Doing = { what: 'copy' | 'choose' | 'drop'; of: string } | { what: 'back' | 'forget'; copy: string; of: string; at: string } | { what: 'fresh' };
const title = (id: string) => id.split('/').slice(1).reverse().join(' / ');
const WORD = /^[\p{L}\p{N}](?:[\p{L}\p{N} _-]*[\p{L}\p{N}])?$/u;
const seed = () => Array.from(crypto.getRandomValues(new Uint8Array(10)), (one) => 'abcdefghjkmnpqrstuvwxyz23456789'[one % 31]).join('');

export function Worlds() {
    const { t, locale, problem } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update'), useServerPermission('file.delete'), useServerPermission('file.archive')].every(Boolean);
    const query = useRead<Data>('worlds', 'worlds');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [kind, setKind] = useState<'random' | 'there'>('random');
    const [game, setGame] = useState('');
    const [grain, setGrain] = useState(seed);
    const [wide, setWide] = useState(6144);
    const [world, setWorld] = useState('');
    const link = useChange<{ url: string }, string>((api, copy) => api.get('worlds/link', { copy }), (data) => { location.href = data.url; });
    const done = () => setDoing(null);
    const drop = useChange((api) => (doing!.what === 'drop' ? api.send('post', 'worlds/drop', { of: doing!.of }) : api.send('post', 'worlds/forget', { copy: doing!.what === 'forget' ? doing!.copy : '' })), () => { toast.success(t('worlds.gone')); done(); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const current = data.games.find((one) => one.used);
    // Only for what the game has open does it have to stop.
    const open = (of: string) => data.held || data.games.some((one) => one.used && one.id === of) || data.made.some((one) => one.used && one.id === of);
    const places = [...data.shipped, ...data.made.map((one) => one.name)];
    const place = places.includes(world) ? world : (places[0] ?? '');
    const restarts = doing && (doing.what === 'choose' || doing.what === 'fresh' || ((doing.what === 'copy' || doing.what === 'back') && open(doing.of)));
    const removes = doing && (doing.what === 'drop' || doing.what === 'forget');
    const ready = WORD.test(game) && (kind === 'random' ? WORD.test(grain) : place !== '');
    return (
        <div className='sevend-stack'>
            <Card title={t('worlds.games')}>
                <Quiet>{t('worlds.games_about')}</Quiet>
                {!current && data.now.game && <Quiet>{t('worlds.coming', { name: data.now.game })}</Quiet>}
                {data.games.length === 0 ? <Quiet>{t('worlds.games_none')}</Quiet> : (
                    <ul className='sevend-rows'>
                        {data.games.map((one) => (
                            <Row key={one.id} tone={one.used ? 'good' : 'off'} title={<><Name>{one.game}</Name>{one.used && <span className='sevend-tag'>{t('worlds.used')}</span>}</>} about={listed([t('worlds.on', { name: one.world }), ...(one.size !== null ? [size(one.size, locale)] : []), ...(one.people ? [t('worlds.people', { count: one.people })] : []), ...(one.changed ? [t('worlds.saved', { time: ago(one.changed, locale) })] : [])], locale)}>
                                {writes && <Small onClick={() => setDoing({ what: 'copy', of: one.id })}>{t('worlds.copy')}</Small>}
                                {writes && !one.used && <Small onClick={() => setDoing({ what: 'choose', of: one.id })}>{t('worlds.choose')}</Small>}
                                {writes && !one.used && <Small onClick={() => setDoing({ what: 'drop', of: one.id })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {writes && <Button isSecondary color='grey' className='sevend-text' onClick={() => { setGrain(seed()); setDoing({ what: 'fresh' }); }}>{t('worlds.fresh')}</Button>}
            </Card>

            <Card title={t('worlds.made')}>
                <Quiet>{t('worlds.made_about')}</Quiet>
                {data.made.length === 0 ? <Quiet>{t('worlds.made_none')}</Quiet> : (
                    <ul className='sevend-rows'>
                        {data.made.map((one) => (
                            <Row key={one.id} tone={one.used ? 'good' : 'off'} title={<><Name>{one.name}</Name>{one.used && <span className='sevend-tag'>{t('worlds.used')}</span>}</>} about={listed([...(one.size !== null ? [size(one.size, locale)] : []), t(one.played ? 'worlds.played' : 'worlds.unplayed')], locale)}>
                                {writes && <Small onClick={() => setDoing({ what: 'copy', of: one.id })}>{t('worlds.copy')}</Small>}
                                {writes && !one.used && <Small onClick={() => setDoing({ what: 'drop', of: one.id })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>

            <Card title={t('worlds.copies')}>
                <Quiet>{t('worlds.copies_about')}{data.most > 0 && ` ${t('worlds.most', { count: data.most })}`}</Quiet>
                {data.copies.length === 0 ? <Quiet>{t('worlds.copies_none')}</Quiet> : (
                    <ul className='sevend-rows'>
                        {data.copies.map((one) => (
                            <Row key={one.id} title={<><Name>{title(one.of)}</Name><span className='sevend-tag'>{exactly(one.at, locale)}</span></>} about={listed([t(`worlds.why_${one.why}`), size(one.size, locale), ...(one.by ? [one.by] : [])], locale)}>
                                {writes && <Small onClick={() => setDoing({ what: 'back', copy: one.id, of: one.of, at: one.at })}>{t('worlds.back')}</Small>}
                                {one.packed && <Small onClick={() => link.mutate(one.id)}>{t('worlds.download')}</Small>}
                                {writes && <Small onClick={() => setDoing({ what: 'forget', copy: one.id, of: one.of, at: one.at })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {!!link.error && <p role='alert' className='sevend-wrong'>{problem(link.error)}</p>}
                <Quiet>{t('worlds.regions')}</Quiet>
            </Card>

            <Change
                open={!!doing && !removes}
                title={doing && !removes ? t(`worlds.${doing.what}_ask`, { name: 'of' in doing ? title(doing.of) : '' }) : ''}
                go={doing && !removes ? t(`worlds.${doing.what}`) : ''}
                // What the game does not have open needs no restart.
                state={restarts ? data.state : 'offline'}
                later={doing?.what === 'copy'}
                other={doing?.what === 'copy' ? { label: t('worlds.running'), about: t('worlds.running_about') } : undefined}
                run={(api, how) => (doing!.what === 'fresh' && !ready ? Promise.reject({ response: { data: { stop: 'fresh_words' } } }) : doing!.what === 'fresh' ? api.send('post', 'worlds/fresh', { ...how, game, ...(kind === 'random' ? { seed: grain, size: wide } : { world: place }) }) : doing!.what === 'back' ? api.send('post', 'worlds/back', { ...how, copy: doing!.copy }) : api.send('post', `worlds/${doing!.what}`, { ...how, of: 'of' in doing! ? doing!.of : '' }))}
                onClose={done}
            >
                {doing && !removes && <p>{t(`worlds.${doing.what}_about`, { time: 'at' in doing ? exactly(doing.at, locale) : '' })}</p>}
                {doing?.what === 'fresh' && (
                    <>
                        <Line id='sevend-game' label={t('worlds.game')} help={t('worlds.game_about')}><Input id='sevend-game' dir='auto' maxLength={40} value={game} onChange={(event) => setGame(event.target.value)} /></Line>
                        <Picks label={t('overview.world')} value={kind} onChange={setKind} options={[{ value: 'random', label: t('worlds.random') }, { value: 'there', label: t('worlds.there') }]} />
                        {kind === 'random' ? (
                            <>
                                <Line id='sevend-seed' label={t('worlds.seed')} help={t('worlds.seed_about')}><Input id='sevend-seed' dir='auto' maxLength={60} value={grain} onChange={(event) => setGrain(event.target.value)} /></Line>
                                <Quiet>{t('worlds.size')}</Quiet>
                                <Picks label={t('worlds.size')} value={wide} onChange={setWide} options={data.sizes.map((one) => ({ value: one, label: String(one) }))} />
                                <p className='sevend-wrong'>{t('worlds.random_about')}</p>
                            </>
                        ) : places.length > 0 && <Line id='sevend-place' label={t('overview.world')}><Select id='sevend-place' value={place} onChange={(value) => setWorld(String(value))} options={places.map((one) => ({ value: one, label: one }))} /></Line>}
                    </>
                )}
            </Change>
            <Ask open={!!removes} danger={doing?.what === 'forget'} title={doing && removes ? t(`worlds.${doing.what}_ask`, { name: title(doing.of) }) : ''} go={t('delete')} pending={drop.isPending} error={drop.error} onClose={() => { drop.reset(); done(); }} onGo={() => drop.mutate()}>
                <p>{doing && removes ? t(`worlds.${doing.what}_about`, { time: 'at' in doing ? exactly(doing.at, locale) : '' }) : ''}</p>
                {doing?.what === 'drop' && data.made.some((one) => one.id === doing.of && one.played) && <p className='sevend-wrong'>{t('worlds.drop_played')}</p>}
            </Ask>
        </div>
    );
}
