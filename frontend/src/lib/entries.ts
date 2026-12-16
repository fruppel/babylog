import type { Baby } from '../api/types'
import { todayDate } from './format'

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
