import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { answered } from './here';

export type Value = string | number | boolean | null;
export interface Job {
    id: number;
    kind: string;
    status: 'waiting' | 'running' | 'done' | 'failed' | 'cancelled';
    step: string;
    note: string | null;
    cancellable: boolean;
    at: string;
    zero: number | null;
    about: { name?: string; count?: number };
}
export interface Time {
    day: number;
    hour: number;
    minute: number;
}
/** The night at hand or the next one; minutes are those of a real clock. */
export interface Moon {
    day: number;
    exact: boolean;
    now: boolean;
    days: number;
    minutes: number | null;
}
export interface Rule {
    every: number;
    range: number;
    dawn: number;
    length: number | null;
}
export interface Player {
    id: number;
    name: string;
    account: string | null;
    cross: string | null;
    level: number | null;
    health: number | null;
    deaths: number | null;
    zombies: number | null;
    ping: number | null;
    at: [number, number, number] | null;
}
export interface Overview {
    state: string;
    reads: boolean;
    memory: { now: number; limit: number };
    up: number;
    job: Job | null;
    next: number | null;
    address: string | null;
    count: number | null;
    names: string[];
    time: Time | null;
    version: string | null;
    frames: number | null;
    raw: string[];
    moon: Moon | null;
    rule: Rule | null;
    name: string | null;
    world: string | null;
    game: string | null;
    most: number | null;
    problems: { word: string; level: 'bad' | 'note'; about: Record<string, string | number>; to: string | null }[];
}
export interface Row {
    id: string;
    group: string;
    kind: 'switch' | 'choice' | 'whole' | 'text' | 'secret';
    value: Value;
    set: boolean;
    usual: Value;
    same: boolean;
    min: number | null;
    max: number | null;
    choices: string[];
    open: boolean;
    bound: boolean;
    shut: boolean;
    world: boolean;
}
export interface Sheet {
    state: string;
    rows: Row[];
    trouble: 'missing' | 'broken' | null;
    mark: string;
    before: { id: string; at: string }[];
    file: string;
}
export interface Listed {
    id: string;
    name: string;
    level?: number;
    until?: string;
    reason?: string;
}
export interface People {
    state: string;
    speaks: boolean;
    reads: boolean;
    players: Player[] | null;
    raw: string[];
    trouble: 'missing' | 'broken' | null;
    admins: Listed[];
    invited: Listed[];
    bans: Listed[];
    known: { id: string; name: string; last: string }[];
    before: { id: string; at: string }[];
}
export interface Answer {
    answer: string[];
    doubt: boolean;
}
export interface Arrival {
    name: string;
    size: number;
    changed: string;
}
export interface Worlds {
    state: string;
    /** The server runs with other settings than the file has now: any game may be the open one. */
    held: boolean;
    games: { id: string; world: string; game: string; used: boolean; size: number | null; changed: string; people: number }[];
    made: { id: string; name: string; used: boolean; size: number | null; played: boolean }[];
    shipped: string[];
    copies: { id: string; at: string; of: string; why: string; by: string | null; size: number; packed: boolean }[];
    most: number;
    now: { world: string | null; game: string | null; seed: string | null; size: number | null };
    sizes: number[];
}
export interface Mod {
    id: string;
    folder: string;
    on: boolean;
    name: string;
    version: string | null;
    author: string | null;
    about: string | null;
    for: string | null;
    old: boolean;
    info: boolean;
    misfit: boolean;
    program: boolean;
    theirs: boolean;
}
export interface Mods {
    state: string;
    open: boolean;
    guarded: boolean | null;
    version: string | null;
    mods: Mod[];
    gone: { id: string; name: string; at: string }[];
    arrivals: Arrival[];
    folder: string;
    hosts: string[];
}
export interface Restart {
    on: boolean;
    times: string[];
    days: number[];
    zone: string;
    minutes: number[];
    message: string;
    copy: boolean;
    moon: boolean;
}
export interface Plan {
    state: string;
    restart: Restart | null;
    next: number | null;
    moved: boolean;
    note: string | null;
    tell: boolean;
    rule: Rule | null;
    time: Time | null;
    moon: Moon | null;
    done: Job[];
}

/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as { response?: { data?: { stop?: string } } } | null)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as { response?: { data?: { about?: Record<string, string | number> } } } | null)?.response?.data?.about ?? {};

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/sevendays`;
    const client = useQueryClient();
    const key = (name: string) => ['sevendays', uuid, name];
    return {
        uuid,
        key,
        client,
        /** Everything on the page may be old after a change. The question whether the page is shown at all is not. */
        renew: () => client.invalidateQueries({ queryKey: ['sevendays', uuid], predicate: (query) => query.queryKey[2] !== 'here' }),
        get: async <T>(path: string, params?: object) => answered<T>((await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data),
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => answered<T>((await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data),
        power: (signal: 'start' | 'stop' | 'restart' | 'kill') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}
export type Api = ReturnType<typeof useApi>;

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean } = {}) {
    const api = useApi();
    return useQuery({ queryKey: api.key(name), queryFn: () => api.get<T>(path), staleTime: 8000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

export function useChange<T, V = void>(run: (api: Api, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    return useMutation({
        mutationFn: (value: V) => run(api, value),
        onSuccess: (data, value) => {
            void api.renew();
            done?.(data, value);
        },
    });
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: Api, file: File, onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string; most: number }>('post', 'mods/upload');
    if (to.most && file.size > to.most * 1_048_576) throw { response: { data: { stop: 'too_large', about: { most: to.most, folder: to.folder } } } };
    const body = new FormData();
    body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const fail = () => reject({ response: { data: { stop: 'upload' } } });
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : fail());
        request.onerror = fail;
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}
