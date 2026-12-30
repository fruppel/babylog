import { Segmented } from '../../components/ui'
import type { AmountKind } from './amountKinds'

const STEP = 10

/** The amount, typed or moved in steps of 10 ml with a thumb, and the kind's choice below it. */
export default function AmountFields({
  kind,
  amount,
  choice,
  onAmount,
  onChoice,
}: {
  kind: AmountKind
  amount: string
  choice: string
  onAmount: (value: string) => void
  onChoice: (value: string) => void
}) {
  const step = (by: number) => onAmount(String(Math.min(kind.maxMl, Math.max(STEP, (Number(amount) || 0) + by))))

  const stepButton = (by: number, sign: string, label: string) => (
    <button
      type="button"
      onClick={() => step(by)}
      aria-label={label}
      className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-3xl font-bold text-emerald-700 ring-1 ring-emerald-100 transition-all hover:bg-emerald-100 active:scale-95"
    >
      {sign}
    </button>
  )

  return (
    <div className="space-y-5">
      <div className="flex items-center justify-center gap-4">
        {stepButton(-STEP, '−', `${STEP} ml weniger`)}
        <div className="flex items-baseline">
          <input
            inputMode="numeric"
            required
            value={amount}
            maxLength={3}
            onChange={(e) => onAmount(e.target.value.replace(/\D/g, ''))}
            onFocus={(e) => e.target.select()}
            aria-label="Menge in Millilitern"
            className="tabular w-28 rounded-xl bg-transparent text-right text-5xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-100"
          />
          <span className="ml-2 text-lg font-semibold text-slate-400">ml</span>
        </div>
        {stepButton(STEP, '+', `${STEP} ml mehr`)}
      </div>
      <Segmented value={choice} onChange={onChoice} options={kind.options} />
    </div>
  )
}
