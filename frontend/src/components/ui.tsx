import { useEffect, type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode } from 'react'
import { CloseIcon } from './Icons'

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: 'primary' | 'soft' | 'danger' | 'ghost'
}

const variants = {
  primary: 'bg-emerald-500 text-white shadow-sm shadow-emerald-500/20 hover:bg-emerald-600 active:bg-emerald-700',
  soft: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 hover:bg-emerald-100',
  danger: 'bg-rose-50 text-rose-500 hover:bg-rose-100',
  ghost: 'text-slate-500 hover:bg-slate-100',
}

export function Button({ variant = 'primary', className = '', ...props }: ButtonProps) {
  return (
    <button
      {...props}
      className={`rounded-xl px-4 py-3 text-sm font-semibold tracking-wide transition-colors disabled:opacity-50 ${variants[variant]} ${className}`}
    />
  )
}

const tones = {
  plain: 'bg-surface ring-emerald-900/5',
  soft: 'bg-emerald-50 ring-emerald-100',
  accent: 'bg-emerald-500 text-white ring-emerald-500',
}

/**
 * The background is a tone, not a class to pass in: two `bg-` classes on one element are decided by
 * their order in the stylesheet, not in the attribute, so an override can silently lose.
 */
export function Card({ children, className = '', tone = 'plain' }: { children: ReactNode; className?: string; tone?: keyof typeof tones }) {
  return <div className={`rounded-2xl p-4 shadow-sm ring-1 ${tones[tone]} ${className}`}>{children}</div>
}

export function Field({ label, children, hint }: { label: string; children: ReactNode; hint?: string }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</span>
      {children}
      {hint && <span className="mt-1 block text-xs text-slate-400">{hint}</span>}
    </label>
  )
}

export function Input(props: InputHTMLAttributes<HTMLInputElement>) {
  return (
    <input
      {...props}
      className={`w-full rounded-xl border border-slate-200 bg-surface px-3 py-2.5 text-base text-slate-800 focus:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-100 ${props.className ?? ''}`}
    />
  )
}

export function ErrorNote({ message }: { message: string | null }) {
  if (!message) return null
  return <div className="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-600">{message}</div>
}

/** A panel sliding up from the bottom, the phone's way of a dialog. */
export function Sheet({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose()
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose])

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label={title}>
      <div className="absolute inset-0 bg-black/40 backdrop-blur-[1px]" onClick={onClose} />
      <div className="relative max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-xl sm:rounded-3xl">
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-lg font-bold text-slate-800">{title}</h2>
          <button onClick={onClose} className="rounded-full p-2 text-slate-400 hover:bg-slate-100" aria-label="Schließen">
            <CloseIcon />
          </button>
        </div>
        {children}
      </div>
    </div>
  )
}

/** Two or more mutually exclusive choices as one segmented row. */
export function Segmented<T extends string>({
  value,
  options,
  onChange,
}: {
  value: T
  options: { value: T; label: string }[]
  onChange: (value: T) => void
}) {
  return (
    <div className="flex rounded-xl bg-slate-100 p-1">
      {options.map((o) => (
        <button
          key={o.value}
          type="button"
          onClick={() => onChange(o.value)}
          className={`flex-1 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
            value === o.value ? 'bg-surface text-emerald-700 shadow-sm' : 'text-slate-500'
          }`}
        >
          {o.label}
        </button>
      ))}
    </div>
  )
}

export function Spinner() {
  return (
    <div className="flex justify-center py-12">
      <div className="h-8 w-8 animate-spin rounded-full border-4 border-emerald-100 border-t-emerald-500" />
    </div>
  )
}
