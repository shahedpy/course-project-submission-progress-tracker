import type { Course, DashboardData, Deadline, Project, User } from '@/lib/types'

const apiBase = (import.meta.env.VITE_API_URL || '/api').replace(/\/$/, '')
export const tokenKey = 'cpspt_token'

type ApiOptions = Omit<RequestInit, 'body'> & {
  body?: BodyInit | Record<string, unknown>
}

export async function apiRequest<T>(path: string, options: ApiOptions = {}): Promise<T> {
  const headers = new Headers(options.headers)
  const token = sessionStorage.getItem(tokenKey)
  if (token) {
    headers.set('Authorization', `Bearer ${token}`)
  }

  let body: BodyInit | undefined
  if (options.body instanceof FormData || typeof options.body === 'string') {
    body = options.body
  } else if (options.body) {
    headers.set('Content-Type', 'application/json')
    body = JSON.stringify(options.body)
  }

  const response = await fetch(`${apiBase}${path}`, {
    ...options,
    headers,
    body,
  })

  if (response.status === 204) {
    return undefined as T
  }

  const payload = (await response.json()) as {
    message?: string
    errors?: Record<string, string[]>
  } & T

  if (!response.ok) {
    const validationMessage = payload.errors
      ? Object.values(payload.errors).flat().join(' ')
      : undefined
    throw new Error(validationMessage || payload.message || 'The request could not be completed.')
  }

  return payload
}

export async function downloadSubmission(id: number, storedPath: string): Promise<void> {
  const extension = storedPath.split('.').pop() || 'file'
  await downloadProtectedFile(`/submissions/${id}/file`, `submission-${id}.${extension}`)
}

export async function downloadProjectDocumentFile(path: string, fileName: string): Promise<void> {
  await downloadProtectedFile(path, fileName)
}

async function downloadProtectedFile(path: string, fileName: string): Promise<void> {
  const headers = new Headers()
  const token = sessionStorage.getItem(tokenKey)
  if (token) headers.set('Authorization', `Bearer ${token}`)

  const response = await fetch(`${apiBase}${path}`, { headers })
  if (!response.ok) {
    const payload = (await response.json()) as { message?: string }
    throw new Error(payload.message || 'The file could not be downloaded.')
  }

  const objectUrl = URL.createObjectURL(await response.blob())
  const link = document.createElement('a')
  link.href = objectUrl
  link.download = fileName
  link.click()
  URL.revokeObjectURL(objectUrl)
}

export const api = {
  login: (login: string, password: string) =>
    apiRequest<{ token: string; user: User }>('/auth/login', {
      method: 'POST',
      body: { login, password },
    }),
  me: () => apiRequest<{ user: User }>('/auth/me'),
  logout: () => apiRequest<{ message: string }>('/auth/logout', { method: 'POST' }),
  changePassword: (currentPassword: string, password: string, passwordConfirmation: string) =>
    apiRequest<{ user: User }>('/auth/change-password', {
      method: 'POST',
      body: {
        current_password: currentPassword,
        password,
        password_confirmation: passwordConfirmation,
      },
    }),
  dashboard: () => apiRequest<DashboardData>('/dashboard'),
  projects: () => apiRequest<{ projects: Project[] }>('/projects'),
  courses: () => apiRequest<{ courses: Course[] }>('/courses'),
  users: () => apiRequest<{ users: User[] }>('/users'),
  deadlines: () => apiRequest<{ deadlines: Deadline[] }>('/deadlines'),
}
