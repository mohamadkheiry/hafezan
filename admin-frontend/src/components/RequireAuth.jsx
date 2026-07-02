import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import LoadingSpinner from './LoadingSpinner'
import Icon from './Icon'

export function RequireAuth() {
  const { isAuthenticated, loading, pendingApproval } = useAuth()
  const location = useLocation()

  if (loading) return <LoadingSpinner label="در حال بررسی نشست کاربری..." />
  if (!isAuthenticated) return <Navigate to="/login" state={{ from: location }} replace />
  // اگر همین الان در صفحه‌ی «در انتظار تایید» هستیم، آن را رندر کن (نه ریدایرکت به خودش،
  // که یک حلقه‌ی ریدایرکت بی‌پایان و صفحه‌ی سفید خالی ایجاد می‌کرد).
  if (pendingApproval && location.pathname !== '/pending-approval') {
    return <Navigate to="/pending-approval" replace />
  }

  return <Outlet />
}

export function RequireRole({ roles }) {
  const { hasRole } = useAuth()
  const allowed = Array.isArray(roles) ? roles.some((r) => hasRole(r)) : hasRole(roles)
  if (!allowed) {
    return (
      <div className="card" style={{ margin: 24 }}>
        <EmptyPermissionNotice />
      </div>
    )
  }
  return <Outlet />
}

export function RequirePermission({ permission }) {
  const { hasPermission } = useAuth()
  const allowed = Array.isArray(permission) ? permission.some((p) => hasPermission(p)) : hasPermission(permission)
  if (!allowed) {
    return (
      <div className="card" style={{ margin: 24 }}>
        <EmptyPermissionNotice />
      </div>
    )
  }
  return <Outlet />
}

export function EmptyPermissionNotice() {
  return (
    <div className="empty-state">
      <div className="icon"><Icon name="lock" size={32} /></div>
      <div style={{ fontWeight: 700, marginBottom: 4 }}>شما اجازه دسترسی ندارید</div>
      <div style={{ fontSize: 12.5 }}>برای دسترسی به این بخش، سطح دسترسی لازم را ندارید.</div>
    </div>
  )
}
