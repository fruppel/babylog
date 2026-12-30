import { useCallback, useEffect, useState } from 'react'
import { api } from '../../api/client'
import type { Feeding, Side } from '../../api/types'
import { useBaby } from '../../baby/BabyContext'
import { Button, Card, ErrorNote, Field, Input, Sheet, Spinner } from '../../components/ui'
import { clock, fromLocalInput, time, toLocalInput } from '../../lib/format'
import FeedingForm from './FeedingForm'
import FeedingHistory from './FeedingHistory'
import FeedingWeek from './FeedingWeek'
import { useFeedingTimer } from './useFeedingTimer'

function SideButton({
  side,
  seconds,
  active,
  suggested,
  disabled,
  onTap,
}: {
  side: Side
  seconds: number
  active: boolean
  suggested: boolean
  disabled: boolean
  onTap: () => void
}) {
  return (
    <div className="flex flex-col items-center gap-2">
      <button
        onClick={onTap}
        disabled={disabled}
        aria-pressed={active}
        aria-label={side === 'L' ? 'Links' : 'Rechts'}
        className={`relative flex h-28 w-28 items-center justify-center rounded-full text-5xl font-bold transition-all active:scale-95 ${
          active
            ? 'bg-emerald-500 text-white shadow-lg shadow-emerald-500/30'
            : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 hover:bg-emerald-100'
        }`}
      >
        {side}
        {active && <span className="absolute inset-0 animate-ping rounded-full ring-2 ring-emerald-400 opacity-30" />}
        {suggested && (
          <span className="absolute -top-2 rounded-full bg-surface px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-600 shadow-sm ring-1 ring-emerald-100">
            Als Nächstes
          </span>
        )}
      </button>
      <span className={`tabular text-lg font-semibold ${active ? 'text-slate-800' : 'text-slate-500'}`}>{clock(seconds)}</span>
    </div>
  )
}

/**
 * Stillen: tap L or R to start, the active side filled and counting, tap the other side to switch
 * or the same side to pause; Stop and Zurücksetzen below. Then the week at a glance and every
 * entry, as the other pages list theirs.
 */
export default function BreastfeedingTab() {
  const baby = useBaby()
  const [history, setHistory] = useState<Feeding[] | null>(null)
  const [manual, setManual] = useState(false)
  const [editingStart, setEditingStart] = useState(false)

  const loadHistory = useCallback(async () => {
    const data = await api.get<{ feedings: Feeding[] }>(`/babies/${baby.id}/feedings?type=breast`)
    setHistory(data.feedings)
  }, [baby.id])

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadHistory().catch(() => setHistory([]))
  }, [loadHistory])

  const timer = useFeedingTimer(baby.id, loadHistory)
  const { running } = timer

  if (timer.loading) return <Spinner />

  const suggested = running ? null : timer.nextSide
  // An entry added, corrected or deleted can change which side is next.
  const onEntriesChanged = () => {
    loadHistory()
    timer.refresh()
  }

  return (
    <div className="space-y-4">
      <Card className="px-4 py-6">
        <div className="mb-6 text-center">
          {running ? (
            <>
              <p className="text-xs font-bold uppercase tracking-wide text-slate-400">{running.activeSide ? 'Stillt gerade' : 'Pausiert'}</p>
              <p className="tabular mt-1 text-5xl font-bold text-slate-800">{clock(timer.left + timer.right)}</p>
            </>
          ) : (
            <>
              <p className="text-xs font-bold uppercase tracking-wide text-slate-400">Stillen</p>
              <p className="mt-1 text-lg font-semibold text-slate-700">Tippe auf L oder R, um zu starten</p>
            </>
          )}
        </div>

        <div className="flex justify-center gap-10">
          {(['L', 'R'] as Side[]).map((side) => (
            <SideButton
              key={side}
              side={side}
              seconds={side === 'L' ? timer.left : timer.right}
              active={running?.activeSide === side}
              suggested={suggested === side}
              disabled={timer.busy}
              onTap={() => timer.tap(side)}
            />
          ))}
        </div>

        {running ? (
          <>
            <div className="mt-6 flex items-center justify-between gap-3 text-sm">
              <span className="text-slate-500">Angefangen um {time(running.startedAt)}</span>
              <button onClick={() => setEditingStart(true)} className="font-semibold text-emerald-600">
                Uhrzeit ändern
              </button>
            </div>
            <div className="mt-3 grid grid-cols-2 gap-3">
              <Button variant="danger" disabled={timer.busy} onClick={() => confirm('Timer zurücksetzen? Die laufende Mahlzeit wird verworfen.') && timer.reset()}>
                Zurücksetzen
              </Button>
              <Button disabled={timer.busy} onClick={() => timer.stop()}>
                Stop
              </Button>
            </div>
          </>
        ) : (
          <div className="mt-6 flex items-center justify-between gap-3 text-sm">
            <span className="text-slate-500">Schon vorbei?</span>
            <button onClick={() => setManual(true)} className="font-semibold text-emerald-600">
              Manuell hinzufügen
            </button>
          </div>
        )}
      </Card>

      <ErrorNote message={timer.error} />

      <section>
        <h2 className="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-slate-400">Übersicht</h2>
        <FeedingWeek babyId={baby.id} running={running} version={history} />
      </section>

      <FeedingHistory babyId={baby.id} feedings={history} onChanged={onEntriesChanged} />

      {manual && <FeedingForm babyId={baby.id} onClose={() => setManual(false)} onSaved={onEntriesChanged} />}
      {editingStart && running && (
        <StartSheet startedAt={running.startedAt} onClose={() => setEditingStart(false)} onSave={(iso) => timer.moveStart(iso)} />
      )}
    </div>
  )
}

/** "Bearbeiten": when the feeding really began, for a timer started late. */
function StartSheet({ startedAt, onClose, onSave }: { startedAt: string; onClose: () => void; onSave: (iso: string) => void }) {
  const [value, setValue] = useState(() => toLocalInput(new Date(startedAt)))
  return (
    <Sheet title="Beginn ändern" onClose={onClose}>
      <form
        onSubmit={(e) => {
          e.preventDefault()
          onSave(fromLocalInput(value))
          onClose()
        }}
        className="space-y-4"
      >
        <Field label="Angefangen um" hint="Die Zeit davor wird der Seite zugerechnet, die gerade läuft.">
          <Input type="datetime-local" required value={value} max={toLocalInput(new Date())} onChange={(e) => setValue(e.target.value)} />
        </Field>
        <Button type="submit" className="w-full">
          Speichern
        </Button>
      </form>
    </Sheet>
  )
}
