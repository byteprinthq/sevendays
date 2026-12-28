import { Alert, Button, Card, Input, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Mod, type Mods as Data } from './api';
import { Arrivals } from './Arrivals';
import { Change } from './Changing';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { exactly, listed, useWords } from './words';

type Take = { file: string } | { url: string };

export function Mods() {
    const { t, locale, problem } = useWords();
    const updates = useServerPermission('file.update');
    const all = [useServerPermission('file.create'), useServerPermission('file.delete'), useServerPermission('file.archive'), updates].every(Boolean);
    const query = useRead<Data>('mods', 'mods');
    const [turned, setTurned] = useState<string[]>([]);
    const [review, setReview] = useState(false);
    const [drop, setDrop] = useState<Mod | null>(null);
    const [take, setTake] = useState<Take | null>(null);
    const [url, setUrl] = useState('');
    const [replace, setReplace] = useState(false);
    const [last, setLast] = useState<{ act: 'forget' | 'clear'; id?: string; name: string } | null>(null);
    const remove = useChange((api) => api.send('post', 'mods/drop', { id: drop!.id }), () => { toast.success(t('mods.dropped')); setDrop(null); });
    const gone = useChange<unknown, { act: string; id?: string; name: string }>((api, what) => api.send('post', 'mods/gone', what), (_, what) => { toast.success(t(what.act === 'back' ? 'mods.is_back' : 'worlds.gone')); setLast(null); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const changed = turned.filter((id) => data.mods.some((one) => one.id === id));
    const off = data.state === 'offline';
    const own = data.mods.filter((one) => !one.theirs);
    const programs = own.filter((one) => one.program && one.on !== changed.includes(one.id));
    return (
        <div className='sevend-stack'>
            {!data.open && <Quiet>{t('stops.plan')}</Quiet>}
            {data.guarded && programs.length > 0 && <Alert type='warning'>{t('mods.guard', { name: listed(programs.slice(0, 4).map((one) => one.name), locale) })}</Alert>}
            <Card title={t('mods.title')}>
                <Quiet>{t('mods.about')}</Quiet>
                {data.mods.length === 0 ? <Quiet>{t('mods.empty')}</Quiet> : (
                    <ul className='sevend-rows'>
                        {data.mods.map((one) => {
                            const on = one.on !== changed.includes(one.id);
                            return (
                                <Row key={one.id} title={<Name>{one.name}</Name>} about={<>{listed([...(one.version ? [one.version] : []), ...(one.author ? [one.author] : []), ...(one.theirs ? [t('mods.theirs')] : []), ...(one.info ? [] : [t('mods.no_info')]), ...(one.old ? [t('mods.old')] : []), ...(one.program && !one.theirs ? [t('mods.program')] : [])], locale)}{one.misfit && <><br />{t('mods.misfit', { made: one.for ?? '', now: data.version ?? '' })}</>}{one.about && <><br /><Name>{one.about}</Name></>}</>}>
                                    <Switch checked={on} disabled={!updates || (!data.open && !one.on)} onChange={() => setTurned(changed.includes(one.id) ? changed.filter((id) => id !== one.id) : [...changed, one.id])} label={t(on ? 'on' : 'off')} />
                                    {all && (!one.on || off) && <Small onClick={() => setDrop(one)}>{t('delete')}</Small>}
                                </Row>
                            );
                        })}
                    </ul>
                )}
            </Card>
            {all && data.open && (
                <Card title={t('mods.add')}>
                    <Quiet>{t('mods.add_about')}</Quiet>
                    <Arrivals list={data.arrivals} folder={data.folder}>
                        {(one) => (
                            <>
                                <Small onClick={() => setTake({ file: one.name })}>{t('mods.take')}</Small>
                                <Small onClick={() => { gone.reset(); setLast({ act: 'clear', name: one.name }); }}>{t('delete')}</Small>
                            </>
                        )}
                    </Arrivals>
                    {data.hosts.length > 0 && (
                        <form className='sevend-line' onSubmit={(event) => { event.preventDefault(); if (/^https:\/\/\S+$/.test(url.trim())) setTake({ url: url.trim() }); }}>
                            <Line id='sevend-url' label={t('mods.url')} help={t('mods.url_about', { hosts: listed(data.hosts, locale) })}><Input id='sevend-url' type='url' dir='ltr' maxLength={2000} placeholder='https://github.com/' value={url} onChange={(event) => setUrl(event.target.value)} /></Line>
                            <Small type='submit' disabled={!/^https:\/\/\S+$/.test(url.trim())}>{t('mods.fetch')}</Small>
                        </form>
                    )}
                </Card>
            )}
            {data.gone.length > 0 && (
                <Card title={t('mods.gone')}>
                    <ul className='sevend-rows'>
                        {data.gone.map((one) => (
                            <Row key={`${one.id}/${one.name}`} title={<Name>{one.name}</Name>} about={exactly(one.at, locale)}>
                                {all && <Small disabled={gone.isPending || !data.open} onClick={() => gone.mutate({ act: 'back', id: one.id, name: one.name })}>{t('worlds.back')}</Small>}
                                {all && <Small onClick={() => { gone.reset(); setLast({ act: 'forget', id: one.id, name: one.name }); }}>{t('mods.forget')}</Small>}
                            </Row>
                        ))}
                    </ul>
                    {!!gone.error && !last && <p role='alert' className='sevend-wrong'>{problem(gone.error)}</p>}
                </Card>
            )}
            {changed.length > 0 && (
                <div className='sevend-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='sevend-text' onClick={() => setTurned([])}>{t('discard')}</Button>
                    <Button onClick={() => setReview(true)}>{t('save')}</Button>
                </div>
            )}
            <Change open={review} title={t('mods.ask')} go={t('save')} state={data.state} run={(api, how) => api.send('put', 'mods', { ...how, ids: changed })} onClose={() => setReview(false)} onDone={() => setTurned([])}>
                <p>{t('mods.ask_about')}</p>
            </Change>
            {/* A new mod lies beside the others until the next start; only one that takes the place of another needs the game to stop. */}
            <Change open={take !== null} title={t('mods.take_ask')} go={t('mods.take')} state={replace ? data.state : 'offline'} run={(api, how) => api.send('post', 'url' in take! ? 'mods/fetch' : 'mods/take', { ...how, ...take, replace })} onClose={() => setTake(null)} onDone={() => { setUrl(''); setReplace(false); }}>
                <p>{t('mods.take_about')}</p>
                <Switch checked={replace} onChange={setReplace} label={t('mods.replace')} />
            </Change>
            <Ask open={drop !== null} title={t('mods.drop_ask')} go={t('delete')} pending={remove.isPending} error={remove.error} onClose={() => { remove.reset(); setDrop(null); }} onGo={() => remove.mutate()}>
                <p><Name>{drop?.name}</Name></p>
                <Quiet>{t('mods.drop_about')}</Quiet>
            </Ask>
            <Ask open={last !== null} danger title={t(last?.act === 'clear' ? 'mods.clear_ask' : 'mods.forget_ask')} go={t('delete')} pending={gone.isPending} error={gone.error} onClose={() => { gone.reset(); setLast(null); }} onGo={() => gone.mutate(last!)}>
                <p><Name>{last?.name}</Name></p>
                <Quiet>{t('mods.forget_about')}</Quiet>
            </Ask>
        </div>
    );
}
