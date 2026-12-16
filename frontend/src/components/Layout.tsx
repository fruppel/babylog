import { NavLink, Navigate, Outlet, useLocation } from 'react-router'
import { useBabies } from '../baby/BabyContext'
import { age } from '../lib/format'
import { BabyIcon, BottleIcon, DiaperIcon, HomeIcon, MoreIcon, ScaleIcon } from './Icons'
import { Spinner } from './ui'

const NAV = [
  { to: '/', label: 'Übersicht', icon: HomeIcon },
  { to: '/feeding', label: 'Mahlzeit', icon: BottleIcon },
  { to: '/diapers', label: 'Windel', icon: DiaperIcon },
  { to: '/weight', label: 'Gewicht', icon: ScaleIcon },
  { to: '/more', label: 'Mehr', icon: MoreIcon },
]

/**
 * The signed-in frame: the baby at the top (a switcher when there are several), the screen, and
 * the tab bar at the bottom where a thumb reaches it. Without a baby every screen but "Mehr" sends
 * you to add one first.
 */
export default function Layout() {
  const { babies, baby, loading, select } = useBabies()
  const location = useLocation()

  if (loading) return <Spinner />
  if (!baby && location.pathname !== '/more') return <Navigate to="/more?add=1" replace />

  return (
    <div className="mx-auto flex min-h-screen max-w-lg flex-col">
      <header className="sticky top-0 z-30 flex items-center gap-3 bg-page/90 px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] backdrop-blur">
        <div className="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
          <BabyIcon />
        </div>
        {baby ? (
          <div className="min-w-0 flex-1">
            {babies.length > 1 ? (
              <select
                value={baby.id}
                onChange={(e) => select(Number(e.target.value))}
                className="max-w-full truncate bg-transparent text-lg font-bold text-slate-800 focus:outline-none"
                aria-label="Baby wählen"
              >
                {babies.map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.name}
                  </option>
                ))}
              </select>
            ) : (
              <p className="truncate text-lg font-bold text-slate-800">{baby.name}</p>
            )}
            <p className="text-xs text-slate-500">{age(baby.birthDate)}</p>
          </div>
        ) : (
          <p className="flex-1 text-lg font-bold text-emerald-700">Babylog</p>
        )}
      </header>

      <main className="flex-1 px-4 pb-28">
        <Outlet />
      </main>

      <nav className="fixed inset-x-0 bottom-0 z-30 border-t border-emerald-900/5 bg-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur">
        <div className="mx-auto flex max-w-lg">
          {NAV.map(({ to, label, icon: Icon }) => (
            <NavLink
              key={to}
              to={to}
              end={to === '/'}
              className={({ isActive }) =>
                `flex flex-1 flex-col items-center gap-0.5 py-2.5 text-[11px] font-semibold transition-colors ${
                  isActive ? 'text-emerald-600' : 'text-slate-400 hover:text-slate-600'
                }`
              }
            >
              <Icon />
              {label}
            </NavLink>
          ))}
        </div>
      </nav>
    </div>
  )
}
