// Line icons on a 24px grid, stroke inherits the text colour.
type Props = { className?: string }

const base = {
  viewBox: '0 0 24 24',
  fill: 'none',
  stroke: 'currentColor',
  strokeWidth: 1.8,
  strokeLinecap: 'round' as const,
  strokeLinejoin: 'round' as const,
}

export function HomeIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="M3 10.5 12 3l9 7.5" />
      <path d="M5 9.5V20h5v-6h4v6h5V9.5" />
    </svg>
  )
}

export function BottleIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="M10 2h4M10.5 2v3L8 8v12a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2V8l-2.5-3V2" />
      <path d="M8 12h3M8 16h3" />
    </svg>
  )
}

export function DiaperIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="M3 6h18v3a9 9 0 0 1-9 9 9 9 0 0 1-9-9V6Z" />
      <path d="M3 9c3 0 5 2 5 5M21 9c-3 0-5 2-5 5" />
    </svg>
  )
}

export function ScaleIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <rect x="3" y="4" width="18" height="16" rx="4" />
      <path d="M8.5 10a4.5 4.5 0 0 1 7 0M12 10l1.5-2" />
    </svg>
  )
}

export function MoreIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <circle cx="12" cy="12" r="9" />
      <circle cx="8" cy="12" r=".6" fill="currentColor" />
      <circle cx="12" cy="12" r=".6" fill="currentColor" />
      <circle cx="16" cy="12" r=".6" fill="currentColor" />
    </svg>
  )
}

export function ChevronDown({ className = 'h-5 w-5' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="m6 9 6 6 6-6" />
    </svg>
  )
}

export function ChevronUp({ className = 'h-5 w-5' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="m6 15 6-6 6 6" />
    </svg>
  )
}

export function ChevronLeft({ className = 'h-5 w-5' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="m15 6-6 6 6 6" />
    </svg>
  )
}

export function ChevronRight({ className = 'h-5 w-5' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="m9 6 6 6-6 6" />
    </svg>
  )
}

export function SunIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <circle cx="12" cy="12" r="4" />
      <path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4" />
    </svg>
  )
}

export function PlusIcon({ className = 'h-5 w-5' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="M12 5v14M5 12h14" />
    </svg>
  )
}

export function CloseIcon({ className = 'h-5 w-5' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="M6 6l12 12M18 6 6 18" />
    </svg>
  )
}

export function DropIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11Z" />
    </svg>
  )
}

export function BabyIcon({ className = 'h-6 w-6' }: Props) {
  return (
    <svg {...base} className={className} aria-hidden>
      <circle cx="12" cy="13" r="8" />
      <path d="M9.5 12h.01M14.5 12h.01M10 16c1.2.9 2.8.9 4 0M12 5c-1.5 0-2.5 1-2.5 2" />
    </svg>
  )
}
