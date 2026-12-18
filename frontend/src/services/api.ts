import { z } from 'zod'

const baseUrl = '/api/v1'

export class ApiError extends Error {
  readonly status: number
  readonly fieldErrors: Record<string, string[]>
  readonly retryAfter: number | null
  readonly code: string | null

  constructor(
    status: number,
    message: string,
    options: {
      fieldErrors?: Record<string, string[]>
      retryAfter?: number | null
      code?: string | null
    } = {},
  ) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.fieldErrors = options.fieldErrors ?? {}
    this.retryAfter = options.retryAfter ?? null
    this.code = options.code ?? null
  }
}

const errorBodySchema = z.object({
  message: z.string().optional(),
  errors: z.record(z.string(), z.array(z.string())).optional(),
  retry_after: z.number().optional(),
  code: z.string().optional(),
})

function readCookie(name: string): string | null {
  const match = document.cookie
    .split('; ')
    .find((entry) => entry.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null
}

function toApiError(status: number, payload: unknown): ApiError {
  const parsed = errorBodySchema.safeParse(payload)
  const details = parsed.success ? parsed.data : {}
  return new ApiError(status, details.message ?? `Erreur API (${status})`, {
    fieldErrors: details.errors,
    retryAfter: details.retry_after ?? null,
    code: details.code ?? null,
  })
}

async function request(
  method: string,
  path: string,
  body?: unknown,
): Promise<unknown> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (body !== undefined) headers['Content-Type'] = 'application/json'

  if (method !== 'GET') {
    const token = readCookie('XSRF-TOKEN')
    if (token) headers['X-XSRF-TOKEN'] = token
  }

  const response = await fetch(`${baseUrl}${path}`, {
    method,
    headers,
    credentials: 'same-origin',
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  const payload: unknown = await response.json().catch(() => null)

  if (!response.ok) throw toApiError(response.status, payload)

  return payload
}

export async function apiGet<T>(
  path: string,
  schema: z.ZodType<T>,
): Promise<T> {
  return schema.parse(await request('GET', path))
}

export async function apiPost<T>(
  path: string,
  schema: z.ZodType<T>,
  body?: unknown,
): Promise<T> {
  return schema.parse(await request('POST', path, body ?? {}))
}

/** Requête sans corps de réponse (204). */
export async function apiPostEmpty(
  path: string,
  body: unknown = {},
): Promise<void> {
  await request('POST', path, body)
}

/** Initialise le cookie CSRF (Sanctum SPA) avant une requête d'écriture. */
export async function ensureCsrfCookie(): Promise<void> {
  await request('GET', '/auth/csrf-cookie')
}

export async function apiPatch<T>(
  path: string,
  schema: z.ZodType<T>,
  body: unknown,
): Promise<T> {
  return schema.parse(await request('PATCH', path, body))
}

export async function apiPut<T>(
  path: string,
  schema: z.ZodType<T>,
  body: unknown,
): Promise<T> {
  return schema.parse(await request('PUT', path, body))
}

export async function apiDelete<T>(
  path: string,
  schema: z.ZodType<T>,
): Promise<T> {
  return schema.parse(await request('DELETE', path))
}

/** Requête DELETE sans corps de réponse (204). */
export async function apiDeleteEmpty(path: string): Promise<void> {
  await request('DELETE', path)
}

/** Téléchargement d'un fichier binaire (PDF, CSV, XLSX) ; les erreurs JSON sont converties en ApiError. */
export async function apiGetBlob(
  path: string,
  accept = 'application/pdf',
): Promise<Blob> {
  const response = await fetch(`${baseUrl}${path}`, {
    method: 'GET',
    headers: { Accept: `${accept}, application/json` },
    credentials: 'same-origin',
  })
  if (!response.ok) {
    throw toApiError(response.status, await response.json().catch(() => null))
  }
  return response.blob()
}
