import { BrowserRouter, NavLink, Route, Routes, useNavigate } from 'react-router'
import { api } from './api/client'
import { AuthProvider, useAuth } from './auth/AuthContext'
import ProtectedRoute from './components/ProtectedRoute'
import BabiesPage from './pages/BabiesPage'
import DashboardPage from './pages/DashboardPage'
import LoginPage from './pages/LoginPage'
import UsersPage from './pages/UsersPage'

const PAGES = [
  { path: '/', label: 'Dashboard', element: <DashboardPage /> },
  { path: '/users', label: 'Konten', element: <UsersPage /> },
  { path: '/babies', label: 'Babys', element: <BabiesPage /> },
]

function AdminLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  async function handleLogout() {
    await api.post('/auth/logout').catch(() => {})
    logout()
    navigate('/login')
  }

  return (
    <div className="flex min-h-screen">
      <aside className="flex w-56 shrink-0 flex-col border-r border-emerald-900/5 bg-white">
        <div className="flex items-center gap-2 border-b border-emerald-900/5 px-5 py-5">
          <img src="/favicon.svg" alt="" className="h-8 w-8" />
          <div>
            <p className="font-bold leading-none text-emerald-700">Babylog</p>
            <p className="mt-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Admin</p>
          </div>
        </div>
        <nav className="flex-1 py-3">
          {PAGES.map(({ path, label }) => (
            <NavLink
              key={path}
              to={path}
              end={path === '/'}
              className={({ isActive }) =>
                `block px-5 py-2.5 text-sm transition-colors ${
                  isActive ? 'bg-emerald-50 font-semibold text-emerald-700' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-700'
                }`
              }
            >
              {label}
            </NavLink>
          ))}
        </nav>
        <div className="border-t border-emerald-900/5 px-5 py-4">
          <p className="truncate text-xs text-slate-500">{user?.email}</p>
          <button onClick={handleLogout} className="mt-2 text-xs font-semibold text-slate-400 hover:text-slate-600">
            Abmelden
          </button>
        </div>
      </aside>

      <div className="flex flex-1 flex-col">
        <header className="border-b border-emerald-900/5 bg-white px-8 py-4">
          <Routes>
            {PAGES.map(({ path, label }) => (
              <Route key={path} path={path} element={<h1 className="text-lg font-semibold text-slate-800">{label}</h1>} />
            ))}
          </Routes>
        </header>
        <main className="flex-1 p-8">
          <Routes>
            {PAGES.map(({ path, element }) => (
              <Route key={path} path={path} element={element} />
            ))}
          </Routes>
        </main>
      </div>
    </div>
  )
}

export default function App() {
  return (
    <AuthProvider>
      {/*
        basename must match Vite's base, or every absolute navigation leaves this app: served at
        /admin/, navigate('/login') would send the browser to /login, which the user app answers.
        import.meta.env.BASE_URL is that value with a trailing slash, which BrowserRouter does not want.
      */}
      <BrowserRouter basename={import.meta.env.BASE_URL.replace(/\/$/, '')}>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route element={<ProtectedRoute />}>
            <Route path="/*" element={<AdminLayout />} />
          </Route>
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  )
}
