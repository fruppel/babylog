import { useCallback, useEffect, useState } from 'react'
import { api } from '../../api/client'
import type { Feeding, Side } from '../../api/types'
import { useBaby } from '../../baby/BabyContext'
import { ChevronDown, ChevronUp } from '../../components/Icons'
import { Button, ErrorNote, Field, Input, Sheet, Spinner } from '../../components/ui'
import { clock, fromLocalInput, time, toLocalInput } from '../../lib/format'
import FeedingForm from './FeedingForm'
import FeedingHistory from './FeedingHistory'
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
    <div className="flex flex-col items-center gap-3">
      <button
        onClick={onTap}
        disabled={disabled}
        aria-pressed={active}
        aria-label={side === 'L' ? 'Links' : 'Rechts'}
        className={`relative flex h-28 w-28 items-center justify-center rounded-full border-[5px] border-emerald-400 text-6xl font-bold transition-all active:scale-95 ${
          active ? 'bg-emerald-400 text-white shadow-lg shadow-emerald-400/30' : 'bg-transparent text-emerald-500'
        }`}
      >
        {side}
        {active && <span className="absolute inset-0 animate-ping rounded-full border-2 border-emerald-300 opacity-40" />}
        {suggested && (
          <span className="absolute -top-2 rounded-full bg-white px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-600 shadow-sm ring-1 ring-emerald-100">
            Als Nächstes
          </span>
        )}
      </button>
      <span className="tabular text-3xl font-semibold text-emerald-500">{clock(seconds)}</span>
    </div>
  )
}

/**
 * Stillen, as in the screenshots: tap L or R to start, the active side filled and counting, tap
 * the other side to switch or the same side to pause; Zurücksetzen and Stop below, and a green bar
 * with the start time (Bearbeiten) that opens the list of all feedings.
 */
export default function BreastfeedingTab() {
  const baby = useBaby()
  const [history, setHistory] = useState<Feeding[] | null>(null)
  const [showHistory, setShowHistory] = useState(false)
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

  const lastSide = history?.[0]?.lastSide
  const suggested: Side | null = running ? null : lastSide === 'L' ? 'R' : lastSide === 'R' ? 'L' : null

  return (
    <div className="space-y-3">
      <div className="rounded-3xl bg-emerald-50 px-4 py-8 ring-1 ring-emerald-100">
        {running ? (
          <div className="mb-8 text-center">
            <p className="tabular text-5xl font-semibold text-emerald-500">{clock(timer.left + timer.right)}</p>
            <p className="mt-3 text-xl font-medium text-emerald-500">{running.activeSide ? 'Mahlzeit-Dauer' : 'Pausiert'}</p>
          </div>
        ) : (
          <p className="mx-auto mb-10 max-w-xs text-center text-2xl font-semibold leading-snug text-emerald-500">
            Tippe auf L oder R, um den Timer zu starten
          </p>
        )}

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

        <div className="mt-8 flex justify-center">
          <Button onClick={() => setManual(true)} className="w-full max-w-xs uppercase">
            Manuell hinzufügen
          </Button>
        </div>
      </div>

      <ErrorNote message={timer.error} />

      {running && (
        <div className="grid grid-cols-2 gap-3">
          <Button variant="danger" disabled={timer.busy} className="uppercase" onClick={() => confirm('Timer zurücksetzen? Die laufende Mahlzeit wird verworfen.') && timer.reset()}>
            Zurücksetzen
          </Button>
          <Button variant="danger" disabled={timer.busy} className="uppercase" onClick={() => timer.stop()}>
            Stop
          </Button>
        </div>
      )}

      <div className="overflow-hidden rounded-3xl bg-emerald-500 text-white shadow-sm shadow-emerald-500/20">
        {running ? (
          <div className="px-4 pt-6 text-center">
            <p className="text-2xl font-bold">Um {time(running.startedAt)} angefangen</p>
            <button onClick={() => setEditingStart(true)} className="mt-3 rounded-xl bg-white px-8 py-2.5 text-sm font-bold uppercase tracking-wide text-emerald-600 hover:bg-emerald-50">
              Bearbeiten
            </button>
          </div>
        ) : (
          <p className="px-4 pt-6 text-center text-2xl font-bold">Übersicht</p>
        )}
        <button onClick={() => setShowHistory((s) => !s)} className="flex w-full justify-center py-3" aria-expanded={showHistory} aria-label="Alle Einträge">
          {showHistory ? <ChevronUp className="h-6 w-6" /> : <ChevronDown className="h-6 w-6" />}
        </button>
      </div>

      {showHistory && <FeedingHistory babyId={baby.id} feedings={history} onChanged={loadHistory} />}

      {manual && <FeedingForm babyId={baby.id} onClose={() => setManual(false)} onSaved={loadHistory} />}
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
