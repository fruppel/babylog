import { useRef, useState } from 'react'
import type { Weight } from '../api/types'
import { grams } from '../lib/format'

const W = 340
const H = 180
const PAD = { top: 16, right: 16, bottom: 26, left: 44 }
// Theme variables rather than hex values, so the chart follows the night theme. emerald-600 is 3.8:1
// against white, above the 3:1 a graphical mark needs.
const LINE = 'var(--color-emerald-600)'

const dateFormat = new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'short' })

/**
 * Weight over time: one series, so one hue and no legend; a 2px line with 8px markers, a recessive
 * grid, and a crosshair with the reading under the finger. The list below the chart is the table.
 */
export default function WeightChart({ weights, birthWeight = null }: { weights: Weight[]; birthWeight?: number | null }) {
  const [hover, setHover] = useState<number | null>(null)
  const svg = useRef<SVGSVGElement>(null)

  const points = [...weights].sort((a, b) => a.measuredAt.localeCompare(b.measuredAt))
  if (points.length < 2) return null

  const xs = points.map((p) => new Date(p.measuredAt).getTime())
  const ys = points.map((p) => p.grams)
  const range = birthWeight ? [...ys, birthWeight] : ys
  const [x0, x1] = [Math.min(...xs), Math.max(...xs)]
  const step = 250
  const y0 = Math.floor((Math.min(...range) - 50) / step) * step
  const y1 = Math.ceil((Math.max(...range) + 50) / step) * step
  const sx = (x: number) => PAD.left + ((x - x0) / Math.max(1, x1 - x0)) * (W - PAD.left - PAD.right)
  const sy = (y: number) => PAD.top + (1 - (y - y0) / (y1 - y0)) * (H - PAD.top - PAD.bottom)

  const tickEvery = Math.max(step, Math.ceil((y1 - y0) / 4 / step) * step)
  const ticks: number[] = []
  for (let t = y0; t <= y1; t += tickEvery) ticks.push(t)

  const path = points.map((p, i) => `${i ? 'L' : 'M'}${sx(xs[i]).toFixed(1)},${sy(p.grams).toFixed(1)}`).join(' ')

  function onMove(e: React.PointerEvent) {
    const rect = svg.current!.getBoundingClientRect()
    const x = ((e.clientX - rect.left) / rect.width) * W
    let best = 0
    xs.forEach((v, i) => {
      if (Math.abs(sx(v) - x) < Math.abs(sx(xs[best]) - x)) best = i
    })
    setHover(best)
  }

  const h = hover === null ? null : points[hover]
  const hx = hover === null ? 0 : sx(xs[hover])

  return (
    <div className="relative">
      <svg
        ref={svg}
        viewBox={`0 0 ${W} ${H}`}
        className="w-full touch-none select-none"
        role="img"
        aria-label={`Gewichtsverlauf von ${grams(ys[0])} auf ${grams(ys[ys.length - 1])}`}
        onPointerMove={onMove}
        onPointerDown={onMove}
        onPointerLeave={() => setHover(null)}
      >
        {ticks.map((t) => (
          <g key={t}>
            <line x1={PAD.left} x2={W - PAD.right} y1={sy(t)} y2={sy(t)} stroke="var(--color-slate-200)" strokeWidth={1} />
            <text x={PAD.left - 6} y={sy(t)} textAnchor="end" dominantBaseline="middle" className="fill-slate-400 text-[10px]">
              {(t / 1000).toLocaleString('de-DE')} kg
            </text>
          </g>
        ))}
        <text x={PAD.left} y={H - 6} className="fill-slate-400 text-[10px]">
          {dateFormat.format(new Date(x0))}
        </text>
        <text x={W - PAD.right} y={H - 6} textAnchor="end" className="fill-slate-400 text-[10px]">
          {dateFormat.format(new Date(x1))}
        </text>

        {birthWeight && (
          <g>
            <line x1={PAD.left} x2={W - PAD.right} y1={sy(birthWeight)} y2={sy(birthWeight)} stroke="var(--color-slate-400)" strokeWidth={1} strokeDasharray="4 4" />
            <text x={W - PAD.right} y={sy(birthWeight) - 4} textAnchor="end" className="fill-slate-400 text-[10px]">
              Geburt
            </text>
          </g>
        )}
        {h && <line x1={hx} x2={hx} y1={PAD.top} y2={H - PAD.bottom} stroke="var(--color-slate-400)" strokeWidth={1} strokeDasharray="3 3" />}
        <path d={path} fill="none" stroke={LINE} strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" />
        {points.map((p, i) => (
          <circle key={p.id} cx={sx(xs[i])} cy={sy(p.grams)} r={hover === i ? 5.5 : 4} fill={LINE} stroke="var(--color-surface)" strokeWidth={2} />
        ))}
      </svg>
      {h && (
        <div
          className="pointer-events-none absolute top-0 -translate-x-1/2 rounded-lg bg-slate-800 px-2 py-1 text-xs whitespace-nowrap text-surface shadow"
          style={{ left: `${(hx / W) * 100}%` }}
        >
          <span className="font-semibold">{grams(h.grams)}</span> · {dateFormat.format(new Date(h.measuredAt))}
        </div>
      )}
    </div>
  )
}
