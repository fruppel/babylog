export type Side = 'L' | 'R'
export type Milk = 'breast_milk' | 'formula'

export interface User {
  id: number
  email: string
  roles: string[]
}

export interface Baby {
  id: number
  name: string
  birthDate: string
  sex: 'female' | 'male' | null
  birthWeight: number | null
  /** YYYY-MM-DD; null when vitamin D is not tracked. */
  vitaminDFrom: string | null
  /** Whether pumping one side makes the other one next. */
  pumpingSetsNextSide: boolean
  caregivers: { id: number; email: string }[]
}

export interface Feeding {
  id: number
  type: 'breast' | 'bottle' | 'pumping'
  startedAt: string
  endedAt: string | null
  running: boolean
  leftSeconds: number
  rightSeconds: number
  totalSeconds: number
  activeSide: Side | null
  lastSide: Side | null
  sides: string
  /** Drunk from the bottle, or pumped; null for a breastfeeding. */
  amountMl: number | null
  /** Only for a bottle. */
  milk: Milk | null
  note: string | null
  createdBy: string | null
}

export interface Diaper {
  id: number
  changedAt: string
  wet: boolean
  dirty: boolean
  note: string | null
  createdBy: string | null
}

export interface Weight {
  id: number
  measuredAt: string
  grams: number
  note: string | null
  createdBy: string | null
}

export interface VitaminDDose {
  id: number
  givenAt: string
  createdBy: string | null
}

export interface Summary {
  baby: Baby
  runningFeeding: Feeding | null
  lastFeeding: Feeding | null
  nextSide: Side | null
  lastDiaper: Diaper | null
  lastWeight: Weight | null
  since: string
  vitaminD: VitaminDDose | null
  feedings: { count: number; totalSeconds: number; bottleMl: number }
  pumpedMl: number
  diapers: { count: number; wet: number; dirty: number }
}
