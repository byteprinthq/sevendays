import { Button, Card, Input, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Moon, type Overview as Data, type Rule } from './api';
import { Change } from './Changing';
import type { Go } from './Page';
import { Answered, Dot, Name, Pending, Quiet } from './ui';
import { exactly, gigabytes, listed, span, useWords, type Say as Tell } from './words';

export function Say() {
    const { t, problem } = useWords();
    const [text, setText] = useState('');
    const say = useChange((api) => api.send('post', 'say', { text }), () => {
        setText('');
        toast.success(t('players.said'));
    });
    return (
        <form className='sevend-bar' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
            <Input aria-label={t('players.say')} placeholder={t('players.say')} dir='auto' maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />
            <Button type='submit' isSecondary color='grey' className='sevend-text' disabled={!text.trim()} isLoading={say.isPending}>{t('players.send')}</Button>
            {!!say.error && <p role='alert' className='sevend-wrong'>{problem(say.error)}</p>}
        </form>
    );
}

export const clock = (hour: number, minute: number) => `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;

/** "Tonight", "In 3 days, on day 14", "Every 7 days", as far as it is known. */
export function moonly(t: Tell, moon: Moon | null, rule: Rule | null): string {
    if (rule?.every === 0) return t('moon.never');
    if (!moon) return rule ? t('moon.every', { count: rule.every }) : t('overview.unknown');
    if (moon.now) return t('moon.on');
    if (!moon.exact) return t('moon.around', { day: moon.day });
    return moon.days === 0 ? t('moon.tonight') : t('moon.in', { count: moon.days });
}

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const start = useServerPermission('control.start');
    const speaks = useServerPermission('control.console');
    const restarts = useServerPermission('ext.sevendays.restart');
    const players = useServerPermission('ext.sevendays.players');
    const query = useRead<Data>('overview', 'overview', { every: 15_000 });
    const [ask, setAsk] = useState(false);
    const power = useChange((api) => api.power('start'));
    const save = useChange((api) => api.send('post', 'save'), () => toast.success(t('overview.saved')));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const { memory, time, moon } = data;
    const none = t(running ? 'overview.not_asked' : 'overview.off');
    return (
        <div className='sevend-stack'>
            <dl className='sevend-facts'>
                <div>
                    <dt>{t('overview.server')}</dt>
                    <dd><Dot tone={running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />{t(`state.${data.state}`)}</dd>
                    <Quiet>{data.name ? <Name>{data.name}</Name> : t('overview.no_name')}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.players')}</dt>
                    <dd>{!running ? '0' : data.count !== null ? t('overview.of', { count: data.count, most: data.most ?? '?' }) : t('overview.unknown')}</dd>
                    <Quiet>{data.names.length ? <Name>{listed(data.names.slice(0, 6), locale)}</Name> : data.count === 0 ? t('overview.nobody') : data.count === null ? none : ''}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.time')}</dt>
                    <dd>{time ? t('overview.day', { count: time.day }) : t('overview.unknown')}</dd>
                    <Quiet>{time ? t('overview.clock', { time: clock(time.hour, time.minute) }) : none}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.moon')}</dt>
                    <dd>{moon?.now && <Dot tone='bad' />}{moonly(t, moon, data.rule)}</dd>
                    <Quiet>{moon && !moon.now && moon.exact ? `${t('moon.day', { day: moon.day })}${moon.minutes !== null ? ` ${t('moon.real', { time: span(moon.minutes, locale) })}` : ''}` : moon && !moon.exact ? t('moon.wanders') : ''}</Quiet>
                </div>
            </dl>

            <Card title={t('overview.now')}>
                {!data.reads ? (
                    <Quiet>{t('overview.no_files')}</Quiet>
                ) : (
                    <ul className='sevend-rows'>
                        {!data.problems.some((one) => one.level === 'bad') && <li className='sevend-row'><Dot tone='good' /><div className='sevend-grow'>{t('overview.fine')}</div></li>}
                        {data.problems.map((one) => (
                            <li key={one.word} className='sevend-row'>
                                <Dot tone={one.level === 'bad' ? 'bad' : 'off'} />
                                <div className='sevend-grow'>{t(`checks.${one.word}`, one.about)}</div>
                                {one.to && <Button isSecondary color='grey' className='sevend-text' onClick={() => go(one.to!)}>{t('overview.look')}</Button>}
                            </li>
                        ))}
                        {data.next && <li className='sevend-row'><Dot tone='off' /><div className='sevend-grow'>{t('overview.next', { time: exactly(new Date(data.next * 1000).toISOString(), locale) })}</div></li>}
                    </ul>
                )}
                {running && data.count === null && <Answered label={t('answer.unread')} lines={data.raw} />}
            </Card>

            <Card title={t('overview.quick')}>
                <div className='sevend-row'>
                    {data.state === 'offline' && start && <Button isLoading={power.isPending} onClick={() => power.mutate()}>{t('overview.start')}</Button>}
                    {running && restarts && <Button isSecondary color='grey' className='sevend-text' onClick={() => setAsk(true)}>{t('overview.restart')}</Button>}
                    {running && restarts && speaks && <Button isSecondary color='grey' className='sevend-text' isLoading={save.isPending} onClick={() => save.mutate()}>{t('overview.save')}</Button>}
                </div>
                {running && players && speaks && <Say />}
                {!!(power.error ?? save.error) && <p role='alert' className='sevend-wrong'>{problem(power.error ?? save.error)}</p>}
            </Card>

            <Card title={t('overview.about')}>
                <dl className='sevend-pairs'>
                    {data.address && <div><dt>{t('overview.address')}</dt><dd><bdi dir='ltr'>{data.address}</bdi></dd></div>}
                    <div><dt>{t('overview.version')}</dt><dd>{data.version ? <bdi dir='ltr'>{data.version}</bdi> : t('overview.unknown')}</dd></div>
                    <div><dt>{t('overview.world')}</dt><dd>{data.world ? <Name>{data.world === 'RWG' ? t('worlds.random') : data.world}</Name> : t('overview.unknown')}</dd></div>
                    <div><dt>{t('overview.game')}</dt><dd>{data.game ? <Name>{data.game}</Name> : t('overview.unknown')}</dd></div>
                    <div><dt>{t('overview.memory')}</dt><dd><bdi>{gigabytes(running ? memory.now : 0, locale)}</bdi>{memory.limit > 0 && <Quiet>{t('overview.limit', { most: gigabytes(memory.limit, locale) })}</Quiet>}</dd></div>
                    {data.frames !== null && <div><dt>{t('overview.frames')}</dt><dd>{data.frames}</dd></div>}
                    {running && <div><dt>{t('overview.up')}</dt><dd>{span(data.up / 60, locale)}</dd></div>}
                </dl>
            </Card>
            <Change open={ask} title={t('overview.restart')} go={t('overview.restart')} state={data.state} run={(api, how) => api.send('post', 'restart', how)} onClose={() => setAsk(false)}>
                <p>{t('restart.about')}</p>
                {(moon?.now || moon?.days === 0) && <p className='sevend-wrong'>{t('moon.careful')}</p>}
            </Change>
        </div>
    );
}
