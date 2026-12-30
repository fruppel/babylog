import { useCallback, useEffect, useState } from 'react'
import { api, ApiError } from '../../api/client'
import type { Feeding, Side } from '../../api/types'

interface Received {
  feeding: Feeding | null
  /** Date.now() when the server's figures arrived: the timer counts on from there. */
  at: number
}

/**
 * The running breastfeeding of a baby, kept in step with the server.
 *
 * The server's seconds are as of its own clock; the browser adds the time since the answer
 * arrived. A phone whose clock is off therefore still shows the right duration. It asks again
 * every 15 seconds and whenever the app comes back to the foreground, so a timer started on the
 * other parent's phone appears here too — as does the side to offer next, which the server works out
 * from the feedings and, if the baby is set up so, pumping.
 */
export function useFeedingTimer(babyId: number, onChange: () => void) {
  const [state, setState] = useState<Received>(() => ({ feeding: null, at: Date.now() }))
  const [nextSide, setNextSide] = useState<Side | null>(null)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [now, setNow] = useState(() => Date.now())

  const receive = useCallback((feeding: Feeding | null) => setState({ feeding, at: Date.now() }), [])

  const refresh = useCallback(async () => {
    try {
      const data = await api.get<{ feeding: Feeding | null; nextSide: Side | null }>(`/babies/${babyId}/feedings/current`)
      receive(data.feeding)
      setNextSide(data.nextSide)
    } catch {
      // A missed poll is not worth a message; the next one will try again.
    } finally {
      setLoading(false)
    }
  }, [babyId, receive])

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    refresh()
    const poll = setInterval(refresh, 15000)
    const onVisible = () => document.visibilityState === 'visible' && refresh()
    document.addEventListener('visibilitychange', onVisible)
    return () => {
      clearInterval(poll)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [refresh])

  const running = state.feeding?.running ? state.feeding : null
  const ticking = running?.activeSide != null

  useEffect(() => {
    if (!ticking) return
    const tick = setInterval(() => setNow(Date.now()), 250)
    return () => clearInterval(tick)
  }, [ticking])

  const elapsed = ticking ? Math.max(0, Math.floor((now - state.at) / 1000)) : 0
  const left = (running?.leftSeconds ?? 0) + (running?.activeSide === 'L' ? elapsed : 0)
  const right = (running?.rightSeconds ?? 0) + (running?.activeSide === 'R' ? elapsed : 0)

  /** Runs one request; a 409 carries the feeding as the server has it, which is shown instead. */
  const act = useCallback(
    async (request: () => Promise<Feeding | null>, finished = false) => {
      setBusy(true)
      setError(null)
      try {
        const feeding = await request()
        receive(feeding?.running ? feeding : null)
        // Stopped or reset: the suggestion shows again, and may be another one now.
        if (!feeding?.running) await refresh()
        if (finished) onChange()
      } catch (e) {
        if (e instanceof ApiError && e.status === 409 && e.body.feeding) {
          receive(e.body.feeding as Feeding)
        }
        setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
        await refresh()
      } finally {
        setBusy(false)
        setNow(Date.now())
      }
    },
    [receive, refresh, onChange],
  )

  const tap = (side: Side) =>
    act(() =>
      running
        ? api.post<Feeding>(`/feedings/${running.id}/side`, { side })
        : api.post<Feeding>(`/babies/${babyId}/feedings/start`, { side }),
    )

  const stop = () => running && act(() => api.post<Feeding>(`/feedings/${running.id}/stop`), true)

  const reset = () =>
    running &&
    act(async () => {
      await api.del(`/feedings/${running.id}`)
      return null
    })

  const moveStart = (startedAt: string) =>
    running && act(() => api.patch<Feeding>(`/feedings/${running.id}`, { startedAt }))

  return { running, nextSide, refresh, loading, busy, error, left, right, tap, stop, reset, moveStart }
}
