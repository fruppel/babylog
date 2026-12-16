import { useCallback, useEffect, useState } from 'react'
import { api } from '../api/client'

/** Loads `key` from a GET endpoint and reloads it on demand; null until the first answer. */
export function useList<T>(path: string, key: string) {
  const [items, setItems] = useState<T[] | null>(null)

  const reload = useCallback(async () => {
    const data = await api.get<Record<string, T[]>>(path)
    setItems(data[key])
  }, [path, key])

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    reload().catch(() => setItems([]))
  }, [reload])

  return { items, reload }
}

/** Groups entries by their day label, keeping the order they came in (newest first). */
export function byDay<T>(items: T[], label: (item: T) => string): [string, T[]][] {
  const groups = new Map<string, T[]>()
  for (const item of items) {
    const key = label(item)
    groups.set(key, [...(groups.get(key) ?? []), item])
  }
  return [...groups.entries()]
}
