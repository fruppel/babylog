import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { storedItem, TOKEN_KEY, UNAUTHORIZED_EVENT } from '../api/client'
import type { User } from '../api/types'

interface AuthContextValue {
  user: User | null
  login: (token: string, user: User, remember: boolean) => void
  logout: () => void
  isAuthenticated: boolean
}

const AuthContext = createContext<AuthContextValue | null>(null)

const USER_KEY = 'babylog_admin_user'

function clearStorage() {
  for (const storage of [localStorage, sessionStorage]) {
    storage.removeItem(TOKEN_KEY)
    storage.removeItem(USER_KEY)
  }
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setToken] = useState<string | null>(() => storedItem(TOKEN_KEY))
  const [user, setUser] = useState<User | null>(() => {
    const stored = storedItem(USER_KEY)
    return stored ? (JSON.parse(stored) as User) : null
  })

  const login = useCallback((newToken: string, newUser: User, remember: boolean) => {
    clearStorage()
    const storage = remember ? localStorage : sessionStorage
    storage.setItem(TOKEN_KEY, newToken)
    storage.setItem(USER_KEY, JSON.stringify(newUser))
    setToken(newToken)
    setUser(newUser)
  }, [])

  const logout = useCallback(() => {
    clearStorage()
    setToken(null)
    setUser(null)
  }, [])

  // A token the server refuses (expired, or signed out elsewhere) ends the session here too.
  useEffect(() => {
    window.addEventListener(UNAUTHORIZED_EVENT, logout)
    return () => window.removeEventListener(UNAUTHORIZED_EVENT, logout)
  }, [logout])

  return (
    <AuthContext.Provider value={{ user, login, logout, isAuthenticated: !!token }}>
      {children}
    </AuthContext.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider')
  return ctx
}
