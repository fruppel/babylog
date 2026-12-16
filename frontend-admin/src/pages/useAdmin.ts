import { useCallback, useEffect, useState } from 'react'
import { api } from '../api/client'

/** GET an admin endpoint; `data` is null until it answers. */
export function useAdmin<T>(path: string) {
  const [data, setData] = useState<T | null>(null)
  const [error, setError] = useState<string | null>(null)

  const reload = useCallback(async () => {
    try {
      setData(await api.get<T>(path))
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Fehler beim Laden.')
    }
  }, [path])

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    reload()
  }, [reload])

  return { data, error, reload }
}

const dateFormat = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' })

export function date(iso: string): string {
  return dateFormat.format(new Date(iso.length === 10 ? `${iso}T12:00:00` : iso))
}
