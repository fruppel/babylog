import { useState, type FormEvent } from 'react'
import { Link, Navigate, useNavigate } from 'react-router'
import { api, ApiError } from '../api/client'
import type { User } from '../api/types'
import { useAuth } from '../auth/AuthContext'
import { Button, ErrorNote, Field, Input } from '../components/ui'

/** Sign-in and registration are the same form with a different endpoint and a different link. */
export default function AuthForm({ mode }: { mode: 'login' | 'register' }) {
  const { login, isAuthenticated } = useAuth()
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const register = mode === 'register'

  if (isAuthenticated) return <Navigate to="/" replace />

  async function handleSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setLoading(true)
    try {
      const data = await api.post<{ token: string; user: User }>(register ? '/auth/register' : '/auth/login', { email, password, remember })
      login(data.token, data.user, remember)
      navigate('/')
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Das hat nicht geklappt.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="flex min-h-screen flex-col items-center justify-center bg-gradient-to-b from-emerald-50 to-page p-4">
      <div className="mb-8 text-center">
        <img src="/favicon.svg" alt="" className="mx-auto mb-3 h-16 w-16" />
        <h1 className="text-3xl font-bold text-emerald-700">Babylog</h1>
        <p className="mt-1 text-sm text-slate-500">Stillen, Windeln und Gewicht – für euch beide im Blick.</p>
      </div>

      <div className="w-full max-w-sm rounded-3xl bg-surface p-6 shadow-sm ring-1 ring-emerald-900/5">
        <h2 className="mb-4 text-lg font-bold text-slate-800">{register ? 'Konto erstellen' : 'Anmelden'}</h2>
        <form onSubmit={handleSubmit} className="space-y-4">
          <ErrorNote message={error} />
          <Field label="E-Mail">
            <Input type="email" required autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />
          </Field>
          <Field label="Passwort" hint={register ? 'Mindestens 8 Zeichen.' : undefined}>
            <Input
              type="password"
              required
              minLength={register ? 8 : undefined}
              autoComplete={register ? 'new-password' : 'current-password'}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
            />
          </Field>
          <label className="flex cursor-pointer items-center gap-3 text-sm text-slate-700">
            <input
              type="checkbox"
              checked={remember}
              onChange={(e) => setRemember(e.target.checked)}
              className="h-5 w-5 rounded accent-emerald-500"
            />
            Angemeldet bleiben
          </label>
          <Button type="submit" disabled={loading} className="w-full">
            {loading ? 'Einen Moment …' : register ? 'Registrieren' : 'Anmelden'}
          </Button>
        </form>
      </div>

      <p className="mt-6 text-sm text-slate-500">
        {register ? 'Schon ein Konto? ' : 'Noch kein Konto? '}
        <Link to={register ? '/login' : '/register'} className="font-semibold text-emerald-600 hover:underline">
          {register ? 'Anmelden' : 'Registrieren'}
        </Link>
      </p>
    </div>
  )
}
