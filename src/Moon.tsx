import { Button, Card, Input, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Plan as Data } from './api';
import { ladder, Lead, LEADS } from './Changing';
import { mark } from './mark';
import { clock, moonly } from './Overview';
import { Dot, Line, Pending, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, span, useWords } from './words';

export function Moon() {
    const { t } = useWords();
    const query = useRead<Data>('plan', 'plan', { every: 60_000 });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    return (
        <div className='sevend-stack'>
            <Night data={data} />
            {data.note && <p className='sevend-wrong'>{t(`stops.${data.note}`)}</p>}
            <Restarts key={JSON.stringify(data.restart)} data={data} />
            <Done data={data} />
        </div>
    );
}

function Night({ data }: { data: Data }) {
    const { t, locale, problem } = useWords();
    const speaks = useServerPermission('control.console');
    const tell = useChange<unknown, boolean>((api, on) => api.send('put', 'plan/tell', { on }), () => toast.success(t('saved')));
    const { rule, moon, time } = data;
    return (
        <Card title={t('moon.title')}>
            <p>{moon?.now && <Dot tone='bad' />}<strong>{moonly(t, moon, rule)}</strong></p>
            {rule === null ? <Quiet>{t('moon.no_rule')}</Quiet> : rule.every > 0 && (
                <>
                    <Quiet>{t('moon.rule', { count: rule.every, dusk: clock(22, 0), dawn: clock(rule.dawn, 0) })}{rule.range > 0 && ` ${t('moon.wanders')}`}</Quiet>
                    {time ? <Quiet>{t('moon.time', { day: time.day, time: clock(time.hour, time.minute) })}{moon?.minutes ? ` ${t('moon.real', { time: span(moon.minutes, locale) })}` : ''}</Quiet> : <Quiet>{t('moon.no_time')}</Quiet>}
                    <Switch checked={data.tell} disabled={!speaks || tell.isPending || rule.range > 0} onChange={(on) => tell.mutate(on)} label={t('moon.tell')} />
                    <Quiet>{t('moon.tell_about', { time: clock(8, 0) })}</Quiet>
                </>
            )}
            {!!tell.error && <p role='alert' className='sevend-wrong'>{problem(tell.error)}</p>}
        </Card>
    );
}

function Restarts({ data }: { data: Data }) {
    const { t, locale, problem } = useWords();
    const copies = useServerPermission('ext.sevendays.worlds');
    const files = useServerPermission('file.update');
    const old = data.restart;
    const [on, setOn] = useState(old?.on ?? false);
    const [times, setTimes] = useState(old?.times.length ? old.times : ['05:00']);
    const [days, setDays] = useState(old?.days.length ? old.days : [1, 2, 3, 4, 5, 6, 7]);
    const [lead, setLead] = useState(old ? Math.max(0, ...old.minutes) : 10);
    const [message, setMessage] = useState(old?.message ?? '');
    const [copy, setCopy] = useState(old?.copy ?? false);
    const [moon, setMoon] = useState(old?.moon ?? true);
    const mine = Intl.DateTimeFormat().resolvedOptions().timeZone;
    // Somebody elsewhere set it: their times stay in their zone.
    const zone = old?.on && old.zone ? old.zone : mine;
    const save = useChange((api) => api.send('put', 'plan/restart', { on, times: [...new Set(times.filter(Boolean))], days, zone, minutes: ladder(lead), message, copy, moon }), () => toast.success(t('saved')));
    // The first of January 2024 was a Monday.
    const weekday = (n: number) => new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, n)));
    return (
        <Card title={t('plan.title')}>
            {data.note && <p role='alert' className='sevend-wrong'>{t(`stops.${data.note}`)}</p>}
            {data.next && <p>{t('overview.next', { time: exactly(new Date(data.next * 1000).toISOString(), locale) })}{data.moved && ` ${t('plan.moved')}`}</p>}
            <div ref={mark} className='sevend-ask'>
                <Switch checked={on} onChange={setOn} label={t('plan.on')} />
                {on && (
                    <>
                        <div className='sevend-line'>
                            <span className='sevend-title'>{t('plan.times')}</span>
                            <div className='sevend-row'>
                                {times.map((time, n) => (
                                    <span key={n} className='sevend-time'>
                                        <Input type='time' dir='ltr' aria-label={t('plan.time')} value={time} onChange={(event) => setTimes(times.map((one, at) => (at === n ? event.target.value : one)))} />
                                        {times.length > 1 && <Small onClick={() => setTimes(times.filter((_, at) => at !== n))}>{t('plan.remove')}</Small>}
                                    </span>
                                ))}
                                {times.length < 12 && <Small onClick={() => setTimes([...times, '17:00'])}>{t('plan.add')}</Small>}
                            </div>
                            <Quiet>{t('plan.zone', { zone })}</Quiet>
                        </div>
                        <div className='sevend-picks' role='group' aria-label={t('plan.days')}>
                            {[1, 2, 3, 4, 5, 6, 7].map((n) => <button key={n} type='button' aria-pressed={days.includes(n)} onClick={() => setDays(days.includes(n) ? days.filter((one) => one !== n) : [...days, n])}>{weekday(n)}</button>)}
                        </div>
                        <Lead id='sevend-plan-lead' value={LEADS.includes(lead) ? lead : 10} onChange={setLead} />
                        {lead > 0 && <Line id='sevend-plan-message' label={t('restart.message')} help={t('restart.message_about')}><Input id='sevend-plan-message' dir='auto' maxLength={200} value={message} onChange={(event) => setMessage(event.target.value)} /></Line>}
                        <Switch checked={moon} onChange={setMoon} label={t('plan.moon')} />
                        <Quiet>{t('plan.moon_about')}</Quiet>
                        {copies && files && <Switch checked={copy} onChange={setCopy} label={t('plan.copy')} />}
                    </>
                )}
                {(on || old?.on) && <Button disabled={on && (days.length === 0 || times.every((one) => !one))} isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>}
                {!!save.error && <p role='alert' className='sevend-wrong'>{problem(save.error)}</p>}
            </div>
        </Card>
    );
}

function Done({ data }: { data: Data }) {
    const { t, locale } = useWords();
    if (data.done.length === 0) return null;
    return (
        <Card title={t('done.title')}>
            <ul className='sevend-rows'>
                {data.done.map((job) => <Row key={job.id} tone={job.status === 'done' ? 'good' : job.status === 'failed' ? 'bad' : 'off'} title={t(`job.${job.kind}`)} about={listed([ago(job.at, locale), t(`done.${job.status}`), ...(job.status === 'failed' && job.note ? [t(`stops.${job.note}`)] : [])], locale)} />)}
            </ul>
        </Card>
    );
}
