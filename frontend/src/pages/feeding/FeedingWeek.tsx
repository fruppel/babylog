import { useEffect, useState } from 'react'
import { api } from '../../api/client'
import type { Feeding } from '../../api/types'
import { ChevronLeft, ChevronRight } from '../../components/Icons'
import { Card } from '../../components/ui'
import { minutes } from '../../lib/format'

const DAYS = 7
const HOUR_PX = 18
const weekday = new Intl.DateTimeFormat('de-DE', { weekday: 'short' })
const dayMonth = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit' })
const range = new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'short', year: 'numeric' })

function addDays(date: Date, days: number): Date {
  // setDate, not milliseconds: a day across a daylight-saving change is 23 or 25 hours long.
  const d = new Date(date)
  d.setDate(d.getDate() + days)
  return d
}

function midnight(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate())
}

interface Bar {
  id: number
  top: number
  height: number
  running: boolean
  title: string
}

/**
 * Seven days side by side, midnight at the top: every feeding a bar at the hours it took, so gaps
 * and clusters show at a glance. A feeding across midnight is split over both days. The running
 * one is drawn up to now.
 *
 * `version` changes whenever a feeding was added or changed, which reloads the week.
 */
export default function FeedingWeek({ babyId, running, version }: { babyId: number; running: Feeding | null; version: unknown }) {
  const [lastDay, setLastDay] = useState(() => midnight(new Date()))
  const [feedings, setFeedings] = useState<Feeding[] | null>(null)
  const [now, setNow] = useState(() => Date.now())

  const firstDay = addDays(lastDay, -(DAYS - 1))
  const end = addDays(lastDay, 1)
  const isCurrentWeek = lastDay.getTime() === midnight(new Date()).getTime()

  useEffect(() => {
    let cancelled = false
    const from = encodeURIComponent(firstDay.toISOString())
    const to = encodeURIComponent(end.toISOString())
    api
      .get<{ feedings: Feeding[] }>(`/babies/${babyId}/feedings?type=breast&from=${from}&to=${to}`)
      .then((data) => !cancelled && setFeedings(data.feedings))
      .catch(() => !cancelled && setFeedings([]))
    return () => {
      cancelled = true
    }
    // firstDay and end follow from lastDay.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [babyId, lastDay.getTime(), version])

  // A running bar grows; once a minute is enough at this scale.
  useEffect(() => {
    if (!running) return
    const tick = setInterval(() => setNow(Date.now()), 60000)
    return () => clearInterval(tick)
  }, [running])

  const days = Array.from({ length: DAYS }, (_, i) => addDays(firstDay, i))
  const spans = [
    ...(feedings ?? []).map((f) => ({ f, start: new Date(f.startedAt).getTime(), end: new Date(f.endedAt ?? f.startedAt).getTime(), running: false })),
    ...(running ? [{ f: running, start: new Date(running.startedAt).getTime(), end: now, running: true }] : []),
  ]

  const columns = days.map((day) => {
    const dayStart = day.getTime()
    const dayEnd = addDays(day, 1).getTime()
    const length = dayEnd - dayStart
    const bars: Bar[] = []
    let seconds = 0
    for (const { f, start, end: stop, running: isRunning } of spans) {
      const from = Math.max(start, dayStart)
      const to = Math.min(stop, dayEnd)
      if (to <= from) continue
      // The feeding's own seconds count on the day it started; pauses are not feeding time.
      if (start >= dayStart && start < dayEnd && !isRunning) seconds += f.totalSeconds
      bars.push({
        id: f.id,
        top: ((from - dayStart) / length) * 100,
        height: ((to - from) / length) * 100,
        running: isRunning,
        title: `${new Date(start).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' })} · ${f.sides || '–'} · ${minutes(f.totalSeconds)}`,
      })
    }
    return { day, bars, seconds }
  })

  const daysWithFeedings = columns.filter((c) => c.seconds > 0)
  const average = daysWithFeedings.length ? daysWithFeedings.reduce((sum, c) => sum + c.seconds, 0) / daysWithFeedings.length : 0
  const today = midnight(new Date()).getTime()

  return (
    <Card>
      <div className="mb-4 flex items-start justify-between gap-3">
        <div>
          <p className="text-sm font-semibold text-slate-800">{range.formatRange(firstDay, lastDay)}</p>
          <p className="text-sm text-slate-500">{daysWithFeedings.length ? `Ø ${minutes(average)} Stillzeit am Tag` : 'Keine Einträge in dieser Woche'}</p>
        </div>
        <div className="flex gap-1">
          <button onClick={() => setLastDay(addDays(lastDay, -DAYS))} className="rounded-full p-2 text-emerald-600 hover:bg-emerald-50" aria-label="Vorherige Woche">
            <ChevronLeft />
          </button>
          <button
            onClick={() => setLastDay(addDays(lastDay, DAYS))}
            disabled={isCurrentWeek}
            className="rounded-full p-2 text-emerald-600 hover:bg-emerald-50 disabled:text-slate-200 disabled:hover:bg-transparent"
            aria-label="Nächste Woche"
          >
            <ChevronRight />
          </button>
        </div>
      </div>

      <div className="flex">
        <div className="w-9 shrink-0 pt-9 text-[10px] font-medium text-slate-400">
          <div className="relative" style={{ height: 24 * HOUR_PX }}>
            {[0, 6, 12, 18, 24].map((h) => (
              <span key={h} className="tabular absolute -translate-y-1/2" style={{ top: h * HOUR_PX }}>
                {String(h % 24).padStart(2, '0')}:00
              </span>
            ))}
          </div>
        </div>

        <div className="grid flex-1 grid-cols-7 gap-0.5">
          {columns.map(({ day, bars }) => {
            const isToday = day.getTime() === today
            return (
              <div key={day.getTime()}>
                <div className={`mb-1 h-8 text-center text-[10px] leading-tight ${isToday ? 'font-bold text-emerald-600' : 'text-slate-400'}`}>
                  <div className="font-semibold">{weekday.format(day)}</div>
                  <div className="tabular">{dayMonth.format(day)}</div>
                </div>
                <div
                  className="relative overflow-hidden rounded-md bg-emerald-50/70"
                  style={{
                    height: 24 * HOUR_PX,
                    backgroundImage: 'linear-gradient(to bottom, rgb(16 185 129 / 0.08) 1px, transparent 1px)',
                    backgroundSize: `100% ${3 * HOUR_PX}px`,
                  }}
                >
                  {bars.map((b) => (
                    <div
                      key={`${b.id}-${b.top}`}
                      title={b.title}
                      className={`absolute inset-x-0.5 rounded-[2px] ${b.running ? 'animate-pulse bg-emerald-400' : 'bg-emerald-500'}`}
                      style={{ top: `${b.top}%`, height: `max(2px, ${b.height}%)` }}
                    />
                  ))}
                </div>
              </div>
            )
          })}
        </div>
      </div>
    </Card>
  )
}
