/**
 * Typed fetch helpers for the PHP backend's public API (Phase 10: /api/v1/public/*).
 *
 * Optional by design: when VITE_API_BASE is not set (e.g. in Google AI Studio preview),
 * `isApiConfigured()` is false and the UI falls back to the local, on-device match state.
 *
 *   VITE_API_BASE=https://your-domain.example   (no trailing slash; "" or unset = disabled)
 */

const RAW_BASE = (import.meta.env.VITE_API_BASE as string | undefined) ?? '';
export const API_BASE = RAW_BASE.replace(/\/+$/, '');

export function isApiConfigured(): boolean {
  return API_BASE.length > 0;
}

/** Standard JSON envelope returned by the PHP `Response::json()` helper. */
export interface ApiEnvelope<T> {
  success: boolean;
  message: string;
  data: T;
  errors: Record<string, unknown>;
  meta: { api_version?: string; cached_ttl_sec?: number } & Record<string, unknown>;
}

export interface PublicInningsScore {
  innings_number: number;
  is_super_over: number;
  batting_team_id: number;
  total_runs: number;
  wickets_lost: number;
  overs_text: string;
  target_runs: number | null;
}

/** One row of GET /api/v1/public/live → data.matches[] (extra columns are passed through). */
export interface PublicMatchSummary {
  uuid: string;
  status: string;
  team_a_name?: string;
  team_b_name?: string;
  team_a_short?: string;
  team_b_short?: string;
  team_a_logo?: string | null;
  team_b_logo?: string | null;
  tournament_name?: string;
  venue_name?: string | null;
  scheduled_at_utc?: string | null;
  result_summary?: string | null;
  innings_scores: PublicInningsScore[];
  [key: string]: unknown;
}

export interface PublicLiveFeed {
  matches: PublicMatchSummary[];
  poll_interval_ms: number;
  updated_at_utc: string;
}

export interface PublicCommentary {
  event_seq: number;
  over_label: string;
  badge: string;
  is_wicket: boolean;
  is_boundary: boolean;
  extra_type: string;
  text: string;
}

/** `data.live` block of GET /api/v1/public/match/{uuid}. */
export interface PublicLiveSnapshot {
  has_innings: boolean;
  batting_team: string | null;
  bowling_team: string | null;
  innings_number?: number;
  score_text: string;
  total_runs?: number;
  wickets_lost?: number;
  overs_text: string;
  run_rate: number;
  required_rr: number | null;
  target_runs: number | null;
  runs_needed: number | null;
  balls_remaining: number | null;
  striker: Record<string, unknown> | null;
  non_striker: Record<string, unknown> | null;
  bowler: Record<string, unknown> | null;
  partnership: Record<string, unknown> | null;
  last_six: Array<Record<string, unknown>>;
  commentary: PublicCommentary[];
  state_version: number;
  [key: string]: unknown;
}

export interface PublicMatchCenter {
  match?: Record<string, unknown>;
  live: PublicLiveSnapshot;
  innings?: Array<Record<string, unknown>>;
  poll_interval_ms?: number;
  [key: string]: unknown;
}

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

async function getJson<T>(path: string, signal?: AbortSignal): Promise<T> {
  if (!isApiConfigured()) throw new ApiError('API base URL not configured (VITE_API_BASE).', 0);
  const res = await fetch(`${API_BASE}${path}`, {
    method: 'GET',
    headers: { Accept: 'application/json' },
    credentials: 'omit',
    signal,
  });
  let body: ApiEnvelope<T> | null = null;
  try {
    body = (await res.json()) as ApiEnvelope<T>;
  } catch {
    /* non-JSON */
  }
  if (!res.ok || !body || !body.success) {
    throw new ApiError(body?.message || `Request failed (${res.status})`, res.status);
  }
  return body.data;
}

/** GET /api/v1/public/live — live / innings-break / toss matches (optional search). */
export function fetchLiveMatches(search = '', signal?: AbortSignal): Promise<PublicLiveFeed> {
  const q = search.trim() ? `?q=${encodeURIComponent(search.trim())}` : '';
  return getJson<PublicLiveFeed>(`/api/v1/public/live${q}`, signal);
}

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/** GET /api/v1/public/match/{uuid} — Live Match Center snapshot. `full` adds the full scorecard. */
export function fetchMatchCenter(uuid: string, full = false, signal?: AbortSignal): Promise<PublicMatchCenter> {
  if (!UUID_RE.test(uuid)) return Promise.reject(new ApiError('Invalid match id.', 400));
  return getJson<PublicMatchCenter>(`/api/v1/public/match/${uuid}${full ? '?compact=0' : ''}`, signal);
}
