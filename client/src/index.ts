type Id = string | number;
type Scalar = string | number | boolean;
type Comparisons = Partial<Record<'eq' | 'ne' | 'gt' | 'gte' | 'lt' | 'lte' | 'contains' | 'like', Scalar>>
  & { in?: readonly Scalar[]; null?: boolean };

export interface Query {
  filter?: Record<string, Scalar | Comparisons>;
  scope?: Record<string, Scalar | readonly Scalar[]>;
  include?: readonly string[];
  match?: readonly string[];
  sort?: readonly string[];
  fields?: Record<string, readonly string[]>;
  count?: readonly string[];
  sum?: readonly string[];
  avg?: readonly string[];
  exists?: readonly string[];
  page?: number;
  per_page?: number;
}

export interface Page<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  next_page_url: string | null;
  prev_page_url: string | null;
}

export class EpiError extends Error {
  constructor(public status: number, message: string, public errors: Record<string, string[]> = {}) {
    super(message);
    this.name = 'EpiError';
  }
}

export function encodeQuery(query: Query): string {
  const params = new URLSearchParams();
  const scalar = (value: Scalar) => typeof value === 'boolean' ? String(Number(value)) : String(value);
  for (const [field, value] of Object.entries(query.filter ?? {})) {
    const key = 'filter[' + field + ']';
    if (typeof value !== 'object') {
      // Preserve literal values even when they start with Epi shorthand operators.
      params.set(key + '[eq]', scalar(value));
      continue;
    }
    for (const [op, arg] of Object.entries(value)) {
      if (Array.isArray(arg)) {
        if (!arg.length) throw new RangeError('IN requires at least one value');
        for (const item of arg) params.append(key + '[in][]', scalar(item));
      } else {
        params.set(key + '[' + op + ']', scalar(arg as Scalar));
      }
    }
  }
  for (const [name, args] of Object.entries(query.scope ?? {})) {
    params.set('scope[' + name + ']', Array.isArray(args) ? args.join(',') : String(args));
  }
  for (const [path, fields] of Object.entries(query.fields ?? {})) {
    params.set('fields[' + path + ']', fields.join(','));
  }
  for (const name of ['include', 'match', 'sort', 'count', 'sum', 'avg', 'exists'] as const) {
    const values = query[name];
    if (values?.length) params.set(name, values.join(','));
  }
  for (const key of ['page', 'per_page'] as const) {
    if (query[key] !== undefined) params.set(key, String(query[key]));
  }
  return params.toString();
}

function segment(value: Id): string {
  if (!String(value) || value === '.' || value === '..') throw new TypeError('Invalid path segment');
  return encodeURIComponent(String(value));
}

/** Presentation hints from the server. Missing permissions always default to false. */
export type Abilities<Action extends string = string> = Partial<Record<Action, boolean>>;

export interface LoginResult<User, Action extends string = string> {
  user: User;
  token: string;
  abilities?: Abilities<Action>;
}

export function can<Action extends string>(
  subject: {abilities?: Abilities<Action>} | null | undefined, action: NoInfer<Action>,
): boolean {
  return subject?.abilities?.[action] === true;
}

export class Epi {
  constructor(private base: string, private options: {
    token?: () => string | undefined;
    fetch?: typeof fetch;
  } = {}) {}

  login<User, Action extends string = string>(
    credentials: Record<string, unknown>, path = 'login',
  ): Promise<LoginResult<User, Action>> {
    return this.request('POST', path.split('/').map(segment).join('/'), credentials);
  }

  logout(path = 'logout'): Promise<void> {
    return this.request('POST', path.split('/').map(segment).join('/'));
  }

  resource<T, Create = Partial<T>, Update = Partial<Create>>(name: string) {
    const path = name.split('/').map(segment).join('/');
    const one = (id: Id) => path + '/' + segment(id);
    return {
      list: (query?: Query, signal?: AbortSignal) =>
        this.request<Page<T>>('GET', path, undefined, query, signal),
      window: (skip: number, take: number, query?: Omit<Query, 'page' | 'per_page'>) =>
        this.request<{data: T[]}>('GET', path, undefined, query, undefined, {skip, take}),
      show: (id: Id, query?: Query, signal?: AbortSignal) =>
        this.request<{data: T}>('GET', one(id), undefined, query, signal),
      create: (input: Create) => this.request<{data: T}>('POST', path, input),
      update: (id: Id, input: Update) => this.request<{data: T}>('PATCH', one(id), input),
      remove: (id: Id) => this.request<void>('DELETE', one(id)),
    };
  }

  private async request<T>(method: string, path: string, body?: unknown, query?: Query,
                           signal?: AbortSignal, window?: {skip: number; take: number}): Promise<T> {
    const params = new URLSearchParams(encodeQuery(query ?? {}));
    if (window) {
      params.set('skip', String(window.skip));
      params.set('take', String(window.take));
    }
    const url = this.base.replace(/\/+$/, '') + '/' + path + (params.size ? '?' + params : '');
    const headers = new Headers({Accept: 'application/json'});
    const token = this.options.token?.();
    if (token) headers.set('Authorization', 'Bearer ' + token);
    if (body !== undefined) headers.set('Content-Type', 'application/json');
    const send = this.options.fetch ?? globalThis.fetch;
    const response = await send(url, {method, signal, headers, body: JSON.stringify(body)});
    if (response.status === 204) return undefined as T;
    if (!response.ok) {
      const problem = await response.json().catch(() => null);
      throw new EpiError(response.status, problem?.message ?? response.statusText, problem?.errors);
    }
    return response.json();
  }
}
