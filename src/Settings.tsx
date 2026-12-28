import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission, useNavigationBlocker } from '@pterodactyl/sdk';
import { sure } from './address';
import { useMemo, useState } from 'react';
import { useChange, useRead, type Row, type Sheet, type Value } from './api';
import { Change } from './Changing';
import { Ask, Dot, Name, Pending, Quiet, Small } from './ui';
import { exactly, useWords } from './words';

const GROUPS = ['server', 'world', 'rules', 'moon', 'zombies', 'loot', 'claims', 'technical', 'silent'];
/** Choices that say what they are only in words; each has them in every language. */
const CHOSEN = ['GameDifficulty', 'ServerVisibility', 'PlayerKillingMode', 'EnemyDifficulty', 'ZombieFeralSense', 'DropOnDeath', 'DropOnQuit', 'DeathPenalty', 'LandClaimDecayMode'];
const PACE = ['ZombieMove', 'ZombieMoveNight', 'ZombieFeralMove', 'ZombieBMMove'];
const same = (one: Value, other: Value) => JSON.stringify(one) === JSON.stringify(other);

/** What a setting is called: the maker explains most of them, the others keep the name they have in the file. */
export function useNames() {
    const { t } = useWords();
    const known = (row: { id: string; group: string }) => row.group !== 'silent';
    // Some names say it all and have no sentence of their own; the name of a word is never shown to people.
    const word = (key: string) => { const found = t(key); return found === key ? '' : found; };
    return {
        name: (row: { id: string; group: string }) => (known(row) && word(`set.${row.id}`)) || row.id,
        help: (row: { id: string; group: string }) => (known(row) ? word(`help.${row.id}`) : ''),
        known,
        said: (row: Row, value: Value): string =>
            row.kind === 'secret' ? t('settings.hidden') : typeof value === 'boolean' ? t(value ? 'on' : 'off') : value === null || value === '' ? t('settings.none') : row.kind === 'choice' ? choice(t, row.id, String(value)) : String(value),
    };
}
const choice = (t: (key: string) => string, id: string, value: string) => {
    const key = `choice.${PACE.includes(id) ? 'pace' : id}_${value}`;
    const word = CHOSEN.includes(id) || PACE.includes(id) ? t(key) : value;
    return word === key ? value : word;
};

export function Field({ row, value, disabled, onChange }: { row: Row; value: Value; disabled?: boolean; onChange: (value: Value) => void }) {
    const { t } = useWords();
    const id = `sevend-${row.id}`;
    const off = disabled || !row.open;
    if (row.kind === 'switch') return <Switch checked={value === true} disabled={off} onChange={onChange} label={t(value ? 'on' : 'off')} />;
    if (row.kind === 'choice') return <Select id={id} disabled={off} value={String(value ?? '')} onChange={(next) => onChange(String(next))} options={row.choices.map((one) => ({ value: one, label: choice(t, row.id, one) }))} />;
    if (row.kind === 'whole') return <Input id={id} type='number' dir='ltr' inputMode='numeric' disabled={off} min={row.min ?? undefined} max={row.max ?? undefined} step={1} aria-invalid={wrong(row, value)} value={value === null ? '' : String(value)} onChange={(event) => onChange(event.target.value === '' ? null : Number(event.target.value))} />;
    if (row.kind === 'secret') return <Input id={id} type='password' autoComplete='new-password' maxLength={200} disabled={off} placeholder={t(row.set ? 'settings.is_set' : 'settings.not_set')} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
    return <Input id={id} dir='auto' maxLength={1000} disabled={off} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
}
export const wrong = (row: Row, value: Value) => row.kind === 'whole' && (typeof value !== 'number' || (row.min !== null && value < row.min) || (row.max !== null && value > row.max) || !Number.isInteger(value));

export function Settings() {
    const { t, locale, dir } = useWords();
    const { name, help, known, said } = useNames();
    const writes = useServerPermission('file.update');
    const query = useRead<Sheet>('settings', 'settings');
    const [values, setValues] = useState<Record<string, Value>>({});
    const [search, setSearch] = useState('');
    const [only, setOnly] = useState(false);
    const [review, setReview] = useState(false);
    const [closed, setClosed] = useState<string[]>(['technical', 'silent']);
    const [back, setBack] = useState<{ id: string; at: string; changes: Record<string, Value>; whole: boolean } | null>(null);
    const [list, setList] = useState(false);
    const look = useChange<{ changes: Record<string, Value>; whole: boolean }, { id: string; at: string }>((api, one) => api.send('post', 'settings/back', { id: one.id, look: true }), (data, one) => { setList(false); setBack({ ...one, ...data }); });
    // Asked before the browser goes elsewhere, also to another tab of this page.
    useNavigationBlocker(() => !!query.data?.rows.some((row) => row.id in values && !same(values[row.id]!, row.kind === 'secret' ? '' : row.value)), { confirm: sure(t('leave_page')) });
    const data = query.data;
    const rows = useMemo(() => new Map(data?.rows.map((one) => [one.id, one])), [data]);
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (data.trouble === 'missing') return <Card title={t('tabs.settings')}><Quiet>{t('checks.no_config', { file: data.file })}</Quiet></Card>;

    const now = (row: Row): Value => (row.id in values ? values[row.id]! : row.kind === 'secret' ? '' : row.value);
    const changed = data.rows.filter((row) => row.id in values && (row.kind === 'secret' || !same(values[row.id]!, row.value)));
    const set = (row: Row, value: Value) => setValues((old) => ({ ...old, [row.id]: value }));
    const drop = (id: string) => setValues((old) => Object.fromEntries(Object.entries(old).filter(([key]) => key !== id)));
    const bad = changed.filter((row) => wrong(row, now(row)));
    const wanted = search.trim().toLocaleLowerCase();
    const shown = data.rows.filter((row) => (!only || !row.same || row.id in values) && (!wanted || `${name(row)} ${row.id} ${help(row)}`.toLocaleLowerCase().includes(wanted)));
    const table = (some: Row[], next: (row: Row) => Value) => (
        <ul className='sevend-list sevend-scroll' dir={dir}>
            {some.map((row) => (
                <li key={row.id}>
                    <span><bdi>{name(row)}</bdi></span>
                    <strong><Name>{said(row, next(row))}</Name></strong>
                    {row.kind !== 'secret' && <span className='sevend-was'>{t('settings.was', { value: said(row, row.value) })}</span>}
                </li>
            ))}
        </ul>
    );

    return (
        <div className='sevend-stack'>
            {data.trouble === 'broken' && <Alert type='warning'>{t('settings.broken')}</Alert>}
            <Quiet>{t('settings.about')}</Quiet>
            <div className='sevend-bar'>
                <Input type='search' aria-label={t('settings.search')} placeholder={t('settings.search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <Small aria-pressed={only} onClick={() => setOnly(!only)}>{t('settings.only')}</Small>
                {data.before.length > 0 && writes && <Small onClick={() => setList(true)}>{t('settings.back')}</Small>}
            </div>
            {shown.length === 0 && data.trouble === null && <Quiet>{t('settings.nothing')}</Quiet>}
            {GROUPS.filter((group) => shown.some((row) => row.group === group)).map((group) => {
                const open = !!wanted || only || !closed.includes(group);
                return (
                    <section key={group} className='sevend-group'>
                        <h3>
                            <button type='button' aria-expanded={open} aria-controls={`sevend-group-${group}`} onClick={() => setClosed(closed.includes(group) ? closed.filter((one) => one !== group) : [...closed, group])}>
                                <span>{t(`group.${group}`)}</span>
                                <span className='sevend-tag'>{t('settings.count', { count: shown.filter((row) => row.group === group).length })}</span>
                            </button>
                        </h3>
                        {open && (
                            <div id={`sevend-group-${group}`} className='sevend-fields'>
                                {(group === 'world' || group === 'silent') && <Quiet>{t(`settings.${group}`)}</Quiet>}
                                {shown.filter((row) => row.group === group).map((row) => (
                                    <div key={row.id} className='sevend-field'>
                                        <div className='sevend-about'>
                                            <label id={`sevend-${row.id}-label`} htmlFor={`sevend-${row.id}`}>
                                                {row.id in values && changed.includes(row) && <Dot tone='warn' />}
                                                <bdi dir={known(row) ? undefined : 'ltr'}>{name(row)}</bdi>
                                            </label>
                                            {help(row) && <Quiet>{help(row)}</Quiet>}
                                            <Quiet>{[row.min !== null && row.max !== null && t('settings.range', { min: row.min, max: row.max }), !row.same && row.kind !== 'secret' && row.usual !== null && t('settings.usual', { value: said(row, row.usual) })].filter(Boolean).join(' ')}</Quiet>
                                            {!row.open && <Quiet>{t(row.shut ? 'settings.shut' : 'settings.fixed')}</Quiet>}
                                        </div>
                                        <div className='sevend-control'>
                                            <Field row={row} value={now(row)} disabled={!writes} onChange={(value) => (row.kind === 'secret' && value === '' ? drop(row.id) : set(row, value))} />
                                            {row.kind === 'secret' && row.set && row.open && writes && row.id === 'ServerPassword' && <button type='button' className='sevend-link' onClick={() => set(row, '')}>{t(values[row.id] === '' ? 'settings.taken' : 'settings.take')}</button>}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                );
            })}
            {changed.length > 0 && (
                <div className='sevend-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='sevend-text' onClick={() => setValues({})}>{t('discard')}</Button>
                    <Button disabled={bad.length > 0} onClick={() => setReview(true)}>{t('review')}</Button>
                </div>
            )}
            <Change open={review} title={t('settings.ask')} go={t('save')} state={data.state} later run={(api, how) => api.send('post', 'settings', { ...how, mark: data.mark, values: Object.fromEntries(changed.map((row) => [row.id, now(row)])) })} onClose={() => setReview(false)} onDone={() => setValues({})}>
                {bad.length > 0 && <p role='alert' className='sevend-wrong'>{t('stops.value_of', { name: name(bad[0]!) })}</p>}
                {table(changed, now)}
                {changed.some((row) => row.world) && <p className='sevend-wrong'>{t('settings.world_change')}</p>}
            </Change>
            <Ask open={list} title={t('settings.back')} go={t('job.close')} pending={look.isPending} error={look.error} onClose={() => setList(false)} onGo={() => setList(false)}>
                <Quiet>{t('settings.back_about')}</Quiet>
                <ul className='sevend-list sevend-scroll'>
                    {data.before.slice(0, 30).map((one) => (
                        <li key={one.id}><span>{exactly(one.at, locale)}</span><Small onClick={() => look.mutate(one)}>{t('settings.compare')}</Small></li>
                    ))}
                </ul>
            </Ask>
            <Change open={back !== null} title={t('settings.back')} go={t('settings.back_go')} state={data.state} later run={(api, how) => api.send('post', 'settings/back', { ...how, id: back!.id })} onClose={() => setBack(null)}>
                <p>{t('settings.back_to', { time: back ? exactly(back.at, locale) : '' })}</p>
                {back?.whole ? <Quiet>{t('settings.back_whole')}</Quiet> : back && Object.keys(back.changes).length === 0 ? <Quiet>{t('settings.already')}</Quiet> : back && table(Object.keys(back.changes).map((id) => rows.get(id)).filter((row) => row !== undefined), (row) => back.changes[row.id]!)}
            </Change>
        </div>
    );
}
