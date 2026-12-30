import { useState } from 'react'
import AmountTab from './AmountTab'
import { BOTTLE, PUMPING } from './amountKinds'
import BreastfeedingTab from './BreastfeedingTab'

const TABS = [
  { key: 'breast', label: 'Stillen', ready: true },
  { key: 'pumping', label: 'Abpumpen', ready: true },
  { key: 'bottle', label: 'Flasche', ready: true },
  { key: 'solids', label: 'Beikost', ready: false },
] as const

type TabKey = (typeof TABS)[number]['key']

/** Mahlzeit: one tab per kind of feeding. Beikost does not exist yet and says so. */
export default function FeedingPage() {
  const [tab, setTab] = useState<TabKey>('breast')

  return (
    <div>
      <h1 className="sr-only">Mahlzeit</h1>
      <div className="-mx-4 mb-4 flex gap-1 overflow-x-auto border-b border-emerald-900/5 px-2">
        {TABS.map((t) => (
          <button
            key={t.key}
            onClick={() => setTab(t.key)}
            className={`relative shrink-0 px-3 py-3 text-sm font-bold uppercase tracking-wide transition-colors ${
              tab === t.key ? 'text-emerald-600' : 'text-slate-400'
            }`}
          >
            {t.label}
            {tab === t.key && <span className="absolute inset-x-3 bottom-0 h-1 rounded-full bg-emerald-500" />}
          </button>
        ))}
      </div>

      {tab === 'breast' ? (
        <BreastfeedingTab />
      ) : tab === 'bottle' ? (
        <AmountTab key="bottle" kind={BOTTLE} />
      ) : tab === 'pumping' ? (
        <AmountTab key="pumping" kind={PUMPING} />
      ) : (
        <div className="rounded-2xl bg-emerald-50/70 px-6 py-16 text-center">
          <p className="text-lg font-semibold text-emerald-700">Kommt bald</p>
          <p className="mt-1 text-sm text-slate-500">{TABS.find((t) => t.key === tab)?.label} kann noch nicht erfasst werden.</p>
        </div>
      )}
    </div>
  )
}
