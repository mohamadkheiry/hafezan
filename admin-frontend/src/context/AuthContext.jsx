import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import api from '../api/client'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [pendingApproval, setPendingApproval] = useState(false)
  const [forcePasswordChange, setForcePasswordChange] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const loadMe = useCallback(async () => {
    try {
      const { data } = await api.get('/auth/me')
      setUser(data.user)
      setPendingApproval(!!data.pending_approval)
      setForcePasswordChange(!!data.force_password_change)
      return data
    } catch {
      setUser(null)
      setPendingApproval(false)
      setForcePasswordChange(false)
      return null
    }
  }, [])

  useEffect(() => {
    let mounted = true
    ;(async () => {
      await api.ensureCsrf().catch(() => {})
      await loadMe()
      if (mounted) setLoading(false)
    })()
    return () => {
      mounted = false
    }
  }, [loadMe])

  const login = useCallback(
    async (username, password, captcha) => {
      setError(null)
      const payload = { username, password }
      if (captcha) {
        payload.captcha = captcha.value
        payload.captcha_token = captcha.token
      }
      const { data } = await api.post('/auth/login', payload)
      setUser(data.user)
      setPendingApproval(!!data.pending_approval)
      setForcePasswordChange(!!data.force_password_change)
      return data
    },
    []
  )

  const logout = useCallback(async () => {
    try {
      await api.post('/auth/logout')
    } finally {
      setUser(null)
      setPendingApproval(false)
      setForcePasswordChange(false)
    }
  }, [])

  const switchRole = useCallback(async (roleId) => {
    const { data } = await api.post('/auth/switch-role', { role_id: roleId })
    setUser(data.user)
    return data
  }, [])

  const activeRoleSlug = useMemo(() => {
    if (!user || !user.roles) return null
    const active = user.roles.find((r) => r.id === user.active_role_id)
    return active ? active.slug : user.roles[0]?.slug || null
  }, [user])

  const hasPermission = useCallback(
    (slug) => !!user?.permissions?.includes(slug),
    [user]
  )

  const hasRole = useCallback(
    (slug) => !!user?.roles?.some((r) => r.slug === slug),
    [user]
  )

  const value = useMemo(
    () => ({
      user,
      pendingApproval,
      forcePasswordChange,
      loading,
      error,
      activeRoleSlug,
      isAuthenticated: !!user,
      login,
      logout,
      switchRole,
      refresh: loadMe,
      hasPermission,
      hasRole,
    }),
    [user, pendingApproval, forcePasswordChange, loading, error, activeRoleSlug, login, logout, switchRole, loadMe, hasPermission, hasRole]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth باید داخل AuthProvider استفاده شود.')
  return ctx
}
