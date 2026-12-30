import type { Baby, Milk, VitaminDDose } from '../api/types'
import { todayDate, toLocalInput } from './format'

export const DIAPER_KINDS = [
  { label: 'Nass', wet: true, dirty: false, emoji: '💧' },
  { label: 'Voll', wet: false, dirty: true, emoji: '💩' },
  { label: 'Beides', wet: true, dirty: true, emoji: '💧💩' },
  { label: 'Trocken', wet: false, dirty: false, emoji: '✨' },
]

export function diaperLabel(d: { wet: boolean; dirty: boolean }): string {
  return DIAPER_KINDS.find((k) => k.wet === d.wet && k.dirty === d.dirty)!.label
}

export function diaperEmoji(d: { wet: boolean; dirty: boolean }): string {
  return DIAPER_KINDS.find((k) => k.wet === d.wet && k.dirty === d.dirty)!.emoji
}

export const MILKS: { value: Milk; label: string }[] = [
  { value: 'breast_milk', label: 'Muttermilch' },
  { value: 'formula', label: 'Pulvermilch' },
]

export function milkLabel(milk: Milk | null): string {
  return MILKS.find((m) => m.value === milk)?.label ?? '–'
}

export const PUMPED_SIDES = [
  { value: 'L', label: 'Links' },
  { value: 'LR', label: 'Beide' },
  { value: 'R', label: 'Rechts' },
]

/** A whole number of millilitres from 1 to `max`, or null. */
export function parseMl(input: string, max: number): number | null {
  const s = input.trim()
  const ml = /^\d+$/.test(s) ? Number(s) : 0
  return ml >= 1 && ml <= max ? ml : null
}

/**
 * "4120", "4.120" (German thousands) and "4,12" (kg) all mean 4120 g: a scale shows one or the
 * other, and nobody should have to convert at the changing table.
 */
export function parseGrams(input: string): number | null {
  const s = input.trim().replace(/\s|g$/gi, '')
  if (/^\d{1,2},\d{1,3}$/.test(s) || /^\d{1,2}\.\d{1,2}$/.test(s)) return Math.round(parseFloat(s.replace(',', '.')) * 1000)
  if (/^\d{1,2}\.\d{3}$/.test(s)) return Number(s.replace('.', ''))
  if (/^\d+$/.test(s)) return Number(s)
  return null
}

/** Only once the baby's start day has come; without a start day, never. */
export function vitaminDDue(baby: Baby): boolean {
  return baby.vitaminDFrom !== null && baby.vitaminDFrom <= todayDate()
}

/**
 * The last `count` local days, today first, each with its dose or null. Days before the start day
 * are left out, so they do not look missed — unless a dose was given on one.
 */
export function vitaminDDays(baby: Baby, doses: VitaminDDose[], count: number) {
  const dateOf = (date: Date) => toLocalInput(date).slice(0, 10)
  const byDate = new Map(doses.map((d) => [dateOf(new Date(d.givenAt)), d]))
  const now = new Date()
  return Array.from({ length: count }, (_, i) => {
    // Noon, so a clock change never moves it to the neighbouring day.
    const date = new Date(now.getFullYear(), now.getMonth(), now.getDate() - i, 12)
    return { date, isToday: i === 0, dose: byDate.get(dateOf(date)) ?? null }
  }).filter(({ date, dose }) => dose !== null || (baby.vitaminDFrom !== null && baby.vitaminDFrom <= dateOf(date)))
}
