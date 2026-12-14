export interface User {
  id: number
  email: string
  roles: string[]
}

export interface AdminUser extends User {
  createdAt: string
  babies: number
}

export interface AdminBaby {
  id: number
  name: string
  birthDate: string
  sex: 'female' | 'male' | null
  caregivers: { id: number; email: string }[]
  createdAt: string
  feedings: number
  diapers: number
  weights: number
}

export interface Stats {
  users: number
  babies: number
  feedings: number
  diapers: number
  weights: number
  newUsers7d: number
  activeBabies7d: number
}
