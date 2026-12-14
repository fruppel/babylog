import { Navigate, Outlet } from 'react-router'
import { useAuth } from '../auth/AuthContext'

export default function ProtectedRoute() {
  const { isAuthenticated, user, logout } = useAuth()

  if (!isAuthenticated) {
    return <Navigate to="/login" replace />
  }

  if (!user?.roles.includes('ROLE_ADMIN')) {
    return (
      <div className="flex min-h-screen items-center justify-center p-4">
        <div className="w-full max-w-sm rounded-2xl bg-white p-8 text-center shadow-sm ring-1 ring-emerald-900/5">
          <h1 className="mb-2 text-lg font-semibold text-slate-800">Kein Zugriff</h1>
          <p className="mb-6 text-sm text-slate-500">
            Das Konto <span className="text-slate-700">{user?.email}</span> hat keine Admin-Rechte.
          </p>
          <button onClick={logout} className="text-sm font-semibold text-emerald-600 hover:text-emerald-700">
            Mit einem anderen Konto anmelden
          </button>
        </div>
      </div>
    )
  }

  return <Outlet />
}
