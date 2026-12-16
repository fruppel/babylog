import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api/client'
import type { Summary } from '../api/types'
import { useBaby } from '../baby/BabyContext'
import { BottleIcon, DiaperIcon, ScaleIcon } from '../components/Icons'
import { Card, Spinner } from '../components/ui'
import { ago, clock, day, kilograms, minutes, time, todayStartIso } from '../lib/format'
import { diaperLabel } from '../lib/entries'

/** Übersicht: when the baby last ate and on which side, the last diaper, the last weight, today's counts. */
export default function HomePage() {
  const baby = useBaby()
  const [summary, setSummary] = useState<Summary | null>(null)
  const [, setTick] = useState(0)

  const load = useCallback(async () => {
    setSummary(await api.get<Summary>(`/babies/${baby.id}/summary?since=${encodeURIComponent(todayStartIso())}`))
  }, [baby.id])

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load().catch(() => {})
    const poll = setInterval(() => load().catch(() => {}), 30000)
    // "vor 5 Min." moves on between polls.
    const tick = setInterval(() => setTick((t) => t + 1), 30000)
    return () => {
      clearInterval(poll)
      clearInterval(tick)
    }
  }, [load])

  if (!summary) return <Spinner />

  const { runningFeeding: running, lastFeeding, lastDiaper, lastWeight } = summary

  return (
    <div className="space-y-4">
      <Link to="/feeding" className="block">
        <Card className={running ? 'bg-emerald-500 text-white ring-emerald-500' : ''}>
          <div className="flex items-start gap-3">
            <div className={`rounded-xl p-2 ${running ? 'bg-white/20' : 'bg-emerald-50 text-emerald-600'}`}>
              <BottleIcon />
            </div>
            <div className="flex-1">
              <p className={`text-xs font-bold uppercase tracking-wide ${running ? 'text-emerald-50' : 'text-slate-400'}`}>Mahlzeit</p>
              {running ? (
                <>
                  <p className="text-xl font-bold">Läuft seit {time(running.startedAt)}</p>
                  <p className="tabular text-sm text-emerald-50">
                    {running.activeSide ? `Gerade ${running.activeSide === 'L' ? 'links' : 'rechts'}` : 'Pausiert'} · bisher {clock(running.totalSeconds)}
                  </p>
                </>
              ) : lastFeeding ? (
                <>
                  <p className="text-xl font-bold text-slate-800">{ago(lastFeeding.endedAt ?? lastFeeding.startedAt)}</p>
                  <p className="text-sm text-slate-500">
                    {time(lastFeeding.startedAt)} · {lastFeeding.sides || '–'} · {minutes(lastFeeding.totalSeconds)}
                  </p>
                </>
              ) : (
                <p className="text-lg font-semibold text-slate-700">Noch keine Mahlzeit</p>
              )}
            </div>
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
                  <p className="text-xl font-bold text-slate-800">{ago(lastDiaper.changedAt)}</p>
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
        <div className="grid grid-cols-3 gap-3 text-center">
          {[
            ['Mahlzeiten', String(summary.feedings.count)],
            ['Stillzeit', minutes(summary.feedings.totalSeconds)],
            ['Windeln', `${summary.diapers.count}`],
          ].map(([label, value]) => (
            <Card key={label} className="px-2 py-3">
              <p className="text-xl font-bold text-emerald-600">{value}</p>
              <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{label}</p>
            </Card>
          ))}
        </div>
        {summary.diapers.count > 0 && (
          <p className="mt-2 px-1 text-xs text-slate-500">
            davon {summary.diapers.wet} nass, {summary.diapers.dirty} voll
          </p>
        )}
      </section>
    </div>
  )
}
