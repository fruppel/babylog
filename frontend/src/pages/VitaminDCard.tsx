import { useEffect, useState } from 'react'
import { api, ApiError } from '../api/client'
import type { Baby, VitaminDDose } from '../api/types'
import { useAuth } from '../auth/AuthContext'
import { SunIcon } from '../components/Icons'
import { Button, Card } from '../components/ui'
import { time, todayStartIso } from '../lib/format'
import { vitaminDDays } from '../lib/entries'
import VitaminDLog from './VitaminDLog'

const weekday = new Intl.DateTimeFormat('de-DE', { weekday: 'short' })

/**
 * Today's vitamin D: one tap when given, and who gave it when for the other parent. Both phones
 * tapping at once get a 409 from the second; reloading then shows the first one's tick. Below it the
 * seven days before, which open the whole log.
 */
export default function VitaminDCard({ baby, dose, onChanged }: { baby: Baby; dose: VitaminDDose | null; onChanged: () => Promise<void> }) {
  const { user } = useAuth()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const [doses, setDoses] = useState<VitaminDDose[] | null>(null)
  const [logOpen, setLogOpen] = useState(false)

  // Also when today's dose changes: ticked or undone, here or on the other phone, or a new day.
  const doseId = dose?.id
  useEffect(() => {
    let stale = false
    api
      .get<{ doses: VitaminDDose[] }>(`/babies/${baby.id}/vitamin-d`)
      .then((data) => !stale && setDoses(data.doses))
      .catch(() => {})
    return () => {
      stale = true
    }
  }, [baby.id, doseId])

  async function act(request: () => Promise<unknown>) {
    setBusy(true)
    setError(null)
    try {
      await request()
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 409)) setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    } finally {
      await onChanged().catch(() => {})
      setBusy(false)
    }
  }

  const by = dose?.createdBy ? (dose.createdBy === user?.email ? 'dir' : dose.createdBy.split('@')[0]) : null

  const week = doses ? vitaminDDays(baby, doses, 8).filter((d) => !d.isToday).reverse() : []

  return (
    <Card tone={dose ? 'plain' : 'soft'}>
      <div className="flex items-center gap-3">
        <div className={`rounded-xl p-2 ${dose ? 'bg-emerald-50 text-emerald-600' : 'bg-surface text-emerald-600'}`}>
          <SunIcon />
        </div>
        <div className="min-w-0 flex-1">
          <p className="text-xs font-bold uppercase tracking-wide text-slate-400">Vitamin D</p>
          {dose ? (
            <p className="font-semibold text-slate-700">
              ✓ Um {time(dose.givenAt)}
              {by && <span className="font-normal text-slate-500"> von {by}</span>}
            </p>
          ) : (
            <p className="font-semibold text-slate-700">Heute noch nicht gegeben</p>
          )}
          {error && <p className="text-sm text-rose-600">{error}</p>}
        </div>
        {dose ? (
          <button disabled={busy} onClick={() => act(() => api.del(`/vitamin-d/${dose.id}`))} className="shrink-0 text-sm font-semibold text-slate-500 disabled:opacity-50">
            Rückgängig
          </button>
        ) : (
          <Button disabled={busy} className="shrink-0 py-2" onClick={() => act(() => api.post(`/babies/${baby.id}/vitamin-d`, { since: todayStartIso() }))}>
            Gegeben
          </Button>
        )}
      </div>
      {week.length > 0 && (
        <button onClick={() => setLogOpen(true)} aria-label="Vitamin-D-Verlauf öffnen" className="mt-3 grid w-full grid-cols-7 border-t border-slate-100 pt-3 text-center">
          {week.map(({ date, dose: given }) => (
            <span key={date.getTime()}>
              <span className="block text-[11px] font-semibold text-slate-400">{weekday.format(date)}</span>
              <span className={`block font-bold ${given ? 'text-emerald-600' : 'text-rose-500'}`}>{given ? '✓' : '✗'}</span>
              <span className="tabular block text-[11px] text-slate-500">{given ? time(given.givenAt) : '–'}</span>
            </span>
          ))}
        </button>
      )}
      {logOpen && doses && <VitaminDLog baby={baby} doses={doses} onClose={() => setLogOpen(false)} />}
    </Card>
  )
}
