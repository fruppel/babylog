import { useState } from 'react'
import { api } from '../api/client'
import type { AdminUser } from '../api/types'
import { useAuth } from '../auth/AuthContext'
import { date, useAdmin } from './useAdmin'

export default function UsersPage() {
  const { user: me } = useAuth()
  const { data, error, reload } = useAdmin<{ users: AdminUser[] }>('/admin/users')
  const [actionError, setActionError] = useState<string | null>(null)

  async function toggleAdmin(user: AdminUser) {
    const admin = !user.roles.includes('ROLE_ADMIN')
    if (!confirm(`${user.email} ${admin ? 'Admin-Rechte geben' : 'die Admin-Rechte nehmen'}?`)) return
    setActionError(null)
    try {
      await api.patch(`/admin/users/${user.id}`, { admin })
      await reload()
    } catch (e) {
      setActionError(e instanceof Error ? e.message : 'Fehler.')
    }
  }

  return (
    <div className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-emerald-900/5">
      {(error || actionError) && <p className="p-4 text-sm text-rose-600">{error ?? actionError}</p>}
      <table className="w-full text-left text-sm">
        <thead className="bg-emerald-50/60 text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th className="px-4 py-3">E-Mail</th>
            <th className="px-4 py-3">Registriert</th>
            <th className="px-4 py-3 text-right">Babys</th>
            <th className="px-4 py-3">Rolle</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data?.users.map((u) => {
            const isAdmin = u.roles.includes('ROLE_ADMIN')
            return (
              <tr key={u.id}>
                <td className="px-4 py-3 text-slate-700">{u.email}</td>
                <td className="px-4 py-3 text-slate-500">{date(u.createdAt)}</td>
                <td className="px-4 py-3 text-right text-slate-500">{u.babies}</td>
                <td className="px-4 py-3">
                  <button
                    onClick={() => toggleAdmin(u)}
                    disabled={u.id === me?.id}
                    title={u.id === me?.id ? 'Die eigenen Rechte können nicht geändert werden.' : undefined}
                    className={`rounded-full px-2.5 py-0.5 text-xs font-semibold disabled:cursor-not-allowed ${
                      isAdmin ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500 hover:bg-slate-200'
                    }`}
                  >
                    {isAdmin ? 'Admin' : 'Nutzer'}
                  </button>
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>
      {data?.users.length === 0 && <p className="p-6 text-center text-sm text-slate-400">Keine Konten.</p>}
    </div>
  )
}
