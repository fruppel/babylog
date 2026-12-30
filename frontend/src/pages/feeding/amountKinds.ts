import type { Feeding } from '../../api/types'
import { MILKS, PUMPED_SIDES } from '../../lib/entries'

/** A kind of entry that is an amount plus one choice, at one moment: what AmountTab needs to know. */
export interface AmountKind {
  type: Feeding['type']
  /** The API field the choice is read from and sent as. */
  choice: 'milk' | 'sides'
  options: { value: string; label: string }[]
  defaultChoice: string
  /** The API's upper bound. */
  maxMl: number
  empty: string
  editTitle: string
}

export const BOTTLE: AmountKind = {
  type: 'bottle',
  choice: 'milk',
  options: MILKS,
  defaultChoice: 'breast_milk',
  maxMl: 500,
  empty: 'Noch keine Flasche eingetragen.',
  editTitle: 'Flasche bearbeiten',
}

export const PUMPING: AmountKind = {
  type: 'pumping',
  choice: 'sides',
  options: PUMPED_SIDES,
  defaultChoice: 'LR',
  maxMl: 999,
  empty: 'Noch nichts abgepumpt.',
  editTitle: 'Abpumpen bearbeiten',
}
