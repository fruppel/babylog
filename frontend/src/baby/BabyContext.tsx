import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { api } from '../api/client'
import type { Baby } from '../api/types'

interface BabyContextValue {
  babies: Baby[]
  baby: Baby | null
  loading: boolean
  select: (id: number) => void
  reload: () => Promise<void>
}

const BabyContext = createContext<BabyContextValue | null>(null)

const SELECTED_KEY = 'babylog_baby'

/** The signed-in user's babies and which one the screens are about, remembered per device. */
export function BabyProvider({ children }: { children: ReactNode }) {
  const [babies, setBabies] = useState<Baby[]>([])
  const [loading, setLoading] = useState(true)
  const [selectedId, setSelectedId] = useState<number | null>(() => {
    const stored = localStorage.getItem(SELECTED_KEY)
    return stored ? Number(stored) : null
  })

  const reload = useCallback(async () => {
    try {
      const data = await api.get<{ babies: Baby[] }>('/babies')
      setBabies(data.babies)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    reload().catch(() => {})
  }, [reload])

  const select = useCallback((id: number) => {
    localStorage.setItem(SELECTED_KEY, String(id))
    setSelectedId(id)
  }, [])

  const baby = babies.find((b) => b.id === selectedId) ?? babies[0] ?? null

  return (
    <BabyContext.Provider value={{ babies, baby, loading, select, reload }}>
      {children}
    </BabyContext.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components
export function useBabies() {
  const ctx = useContext(BabyContext)
  if (!ctx) throw new Error('useBabies must be used inside BabyProvider')
  return ctx
}

/** The selected baby, for screens that are only reachable with one. */
// eslint-disable-next-line react-refresh/only-export-components
export function useBaby(): Baby {
  const { baby } = useBabies()
  if (!baby) throw new Error('useBaby needs a selected baby')
  return baby
}
