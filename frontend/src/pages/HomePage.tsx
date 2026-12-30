import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api/client'
import type { Feeding, Summary } from '../api/types'
import { useBaby } from '../baby/BabyContext'
import { BottleIcon, DiaperIcon, ScaleIcon } from '../components/Icons'
import { Card, Spinner } from '../components/ui'
import { ago, clock, day, kilograms, millilitres, minutes, time, todayStartIso } from '../lib/format'
import { diaperLabel, milkLabel, vitaminDDue } from '../lib/entries'
import VitaminDCard from './VitaminDCard'

function count(n: number) {
  return { value: String(n), unit: '' }
}

function volume(ml: number) {
  return { value: ml.toLocaleString('de-DE'), unit: 'ml' }
}

/**
 * The tile is a third of a phone's width: "1 Std. 7 Min." wraps there and pushes its label out of
 * line with the others. A short number and a small unit stay on one line.
 */
function duration(seconds: number) {
  const total = Math.round(seconds / 60)
  if (total < 60) return { value: String(total), unit: 'Min.' }
  return { value: `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`, unit: 'Std.' }
}

/** "LR · 12 Min." or "Pulvermilch · 120 ml". */
function feedingDetails(f: Feeding): string {
  return f.type === 'bottle' ? `${milkLabel(f.milk)} · ${millilitres(f.amountMl ?? 0)}` : `${f.sides || '–'} · ${minutes(f.totalSeconds)}`
}

/** Übersicht: when the baby last ate and on which side, the last diaper, the last weight, today's counts. */
export default function HomePage() {
  const baby = useBaby()
  const [summary, setSummary] = useState<Summary | null>(null)
  // When the summary arrived: a running feeding's seconds are as of then, and count on from there.
  const [loadedAt, setLoadedAt] = useState(() => Date.now())
  const [now, setNow] = useState(() => Date.now())

  const load = useCallback(async () => {
    setSummary(await api.get<Summary>(`/babies/${baby.id}/summary?since=${encodeURIComponent(todayStartIso())}`))
    setLoadedAt(Date.now())
  }, [baby.id])

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load().catch(() => {})
    const poll = setInterval(() => load().catch(() => {}), 30000)
    const onVisible = () => document.visibilityState === 'visible' && load().catch(() => {})
    document.addEventListener('visibilitychange', onVisible)
    return () => {
      clearInterval(poll)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [load])

  const ticking = summary?.runningFeeding?.activeSide != null
  // Every second while a side is running, so the duration counts like the timer; otherwise
  // "vor 5 Min." only needs to move on between polls.
  useEffect(() => {
    const tick = setInterval(() => setNow(Date.now()), ticking ? 1000 : 30000)
    return () => clearInterval(tick)
  }, [ticking])

  if (!summary) return <Spinner />

  const { runningFeeding: running, lastFeeding, lastDiaper, lastWeight } = summary
  const runningSeconds = running ? running.totalSeconds + (running.activeSide ? Math.max(0, Math.floor((now - loadedAt) / 1000)) : 0) : 0

  // Bottle and pumping only once there was one today: without, the row is the one for breastfeeding.
  const { bottleMl } = summary.feedings
  const { pumpedMl } = summary
  const tiles = [
    { label: 'Mahlzeiten', ...count(summary.feedings.count) },
    { label: 'Stillzeit', ...duration(summary.feedings.totalSeconds) },
    ...(bottleMl > 0 ? [{ label: 'Flasche', ...volume(bottleMl) }] : []),
    ...(pumpedMl > 0 ? [{ label: 'Abgepumpt', ...volume(pumpedMl) }] : []),
    { label: 'Windeln', ...count(summary.diapers.count) },
  ]

  return (
    <div className="space-y-4">
      <Link to="/feeding" className="block">
        <Card tone={running ? 'accent' : 'plain'}>
          <div className="flex items-start gap-3">
            <div className={`rounded-xl p-2 ${running ? 'bg-white/20' : 'bg-emerald-50 text-emerald-600'}`}>
              <BottleIcon />
            </div>
            <div className="flex-1">
              <p className={`text-xs font-bold uppercase tracking-wide ${running ? 'text-white/80' : 'text-slate-400'}`}>
                {running ? (running.activeSide ? 'Stillt gerade' : 'Stillen pausiert') : 'Mahlzeit'}
              </p>
              {running ? (
                <>
                  <p className="tabular text-xl font-bold">{clock(runningSeconds)}</p>
                  <p className="text-sm text-white/80">
                    {running.activeSide ? (running.activeSide === 'L' ? 'Links' : 'Rechts') : 'Pausiert'} · angefangen um {time(running.startedAt)}
                  </p>
                </>
              ) : lastFeeding ? (
                <>
                  <p className="text-xl font-bold text-slate-800">{ago(lastFeeding.endedAt ?? lastFeeding.startedAt, now)}</p>
                  <p className="text-sm text-slate-500">
                    {time(lastFeeding.startedAt)} · {feedingDetails(lastFeeding)}
                  </p>
                </>
              ) : (
                <p className="text-lg font-semibold text-slate-700">Noch keine Mahlzeit</p>
              )}
            </div>
            {running?.activeSide && (
              <p className="flex h-11 w-11 items-center justify-center rounded-full bg-white/20 text-xl font-bold text-white">{running.activeSide}</p>
            )}
            {!running && summary.nextSide && (
              <div className="text-center">
                <p className="text-[10px] font-bold uppercase tracking-wide text-slate-400">Nächste Seite</p>
                <p className="mx-auto mt-1 flex h-11 w-11 items-center justify-center rounded-full border-[3px] border-emerald-400 text-xl font-bold text-emerald-500">
                  {summary.nextSide}
                </p>
              </div>
            )}
          </div>
        </Card>
      </Link>

      <Link to="/diapers" className="block">
        <Card>
          <div className="flex items-start gap-3">
            <div className="rounded-xl bg-emerald-50 p-2 text-emerald-600">
              <DiaperIcon />
            </div>
            <div className="flex-1">
              <p className="text-xs font-bold uppercase tracking-wide text-slate-400">Windel</p>
              {lastDiaper ? (
                <>
                  <p className="text-xl font-bold text-slate-800">{ago(lastDiaper.changedAt, now)}</p>
                  <p className="text-sm text-slate-500">
                    {time(lastDiaper.changedAt)} · {diaperLabel(lastDiaper)}
                  </p>
                </>
              ) : (
                <p className="text-lg font-semibold text-slate-700">Noch keine Windel</p>
              )}
            </div>
          </div>
        </Card>
      </Link>

      <Link to="/weight" className="block">
        <Card>
          <div className="flex items-start gap-3">
            <div className="rounded-xl bg-emerald-50 p-2 text-emerald-600">
              <ScaleIcon />
            </div>
            <div className="flex-1">
              <p className="text-xs font-bold uppercase tracking-wide text-slate-400">Gewicht</p>
              {lastWeight ? (
                <>
                  <p className="text-xl font-bold text-slate-800">{kilograms(lastWeight.grams)}</p>
                  <p className="text-sm text-slate-500">{day(lastWeight.measuredAt)}</p>
                </>
              ) : (
                <p className="text-lg font-semibold text-slate-700">Noch nicht gewogen</p>
              )}
            </div>
          </div>
        </Card>
      </Link>

      <section>
        <h2 className="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-slate-400">Heute</h2>
        <div className={`grid gap-3 text-center ${tiles.length === 4 ? 'grid-cols-2' : 'grid-cols-3'}`}>
          {tiles.map(({ label, value, unit }) => (
            <Card key={label} className="px-2 py-4">
              <p className="tabular whitespace-nowrap text-2xl font-bold leading-none text-emerald-600">
                {value}
                {unit && <span className="ml-1 text-sm font-semibold text-emerald-600/70">{unit}</span>}
              </p>
              <p className="mt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">{label}</p>
            </Card>
          ))}
        </div>
        {summary.diapers.count > 0 && (
          <p className="mt-2 px-1 text-xs text-slate-500">
            davon {summary.diapers.wet} nass, {summary.diapers.dirty} voll
          </p>
        )}
        {vitaminDDue(summary.baby) && (
          <div className="mt-3">
            <VitaminDCard baby={summary.baby} dose={summary.vitaminD} onChanged={load} />
          </div>
        )}
      </section>
    </div>
  )
}
