import type { Baby, VitaminDDose } from '../api/types'
import { Sheet } from '../components/ui'
import { vitaminDDays } from '../lib/entries'
import { day, time } from '../lib/format'

/** Vitamin D day by day: when it was given and by whom, and the days it was not. A time opens for correcting. */
export default function VitaminDLog({
  baby,
  doses,
  onEdit,
  onClose,
}: {
  baby: Baby
  doses: VitaminDDose[]
  onEdit: (dose: VitaminDDose) => void
  onClose: () => void
}) {
  return (
    <Sheet title="Vitamin D" onClose={onClose}>
      <ul className="divide-y divide-slate-100">
        {vitaminDDays(baby, doses, 90).map(({ date, isToday, dose }) => (
          <li key={date.getTime()} className="flex items-center gap-3 py-3">
            <span className="w-28 shrink-0 font-semibold text-slate-700">{day(date.toISOString())}</span>
            {dose ? (
              <>
                <span className="text-emerald-600">✓</span>
                <button
                  onClick={() => onEdit(dose)}
                  aria-label={`Uhrzeit ändern, ${day(dose.givenAt)}`}
                  className="tabular font-semibold text-emerald-600 underline decoration-emerald-500/40 underline-offset-4"
                >
                  {time(dose.givenAt)}
                </button>
                {dose.createdBy && <span className="min-w-0 flex-1 truncate text-right text-sm text-slate-400">{dose.createdBy.split('@')[0]}</span>}
              </>
            ) : (
              <span className={isToday ? 'text-slate-400' : 'text-rose-500'}>{isToday ? 'Noch nicht gegeben' : 'Nicht eingetragen'}</span>
            )}
          </li>
        ))}
      </ul>
    </Sheet>
  )
}
