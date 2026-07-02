import { useEffect, useRef, useState } from 'react'
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { roleLabel } from '../constants/roles'
import api from '../api/client'
import Icon from '../components/Icon'
import { useSiteSettings } from '../context/SiteSettingsContext'

const NAV_ITEMS = [
  { section: 'اصلی', items: [{ to: '/', label: 'داشبورد', icon: 'dashboard' }] },
  {
    section: 'مدیریت کاربران',
    items: [
      { to: '/users', label: 'کاربران', icon: 'users', permission: 'manage_users' },
      { to: '/users/pending', label: 'در انتظار تایید', icon: 'pending', permission: 'approve_users' },
      { to: '/branches', label: 'شعبه‌ها', icon: 'building', permission: 'manage_branches' },
    ],
  },
  {
    section: 'گزارش‌ها',
    items: [
      { to: '/reports/learner', label: 'گزارش قرآن‌آموزان', icon: 'book', roles: ['teacher', 'branch_manager', 'organization_manager', 'quran_learner'] },
      { to: '/reports/teacher', label: 'گزارش مربیان', icon: 'book', roles: ['branch_manager', 'organization_manager', 'teacher'] },
      { to: '/assignments', label: 'تخصیص مربی', icon: 'link', permission: 'manage_assignments' },
    ],
  },
  {
    section: 'محتوای سایت',
    items: [
      { to: '/cms/homepage', label: 'صفحه اصلی', icon: 'home', permission: 'manage_cms' },
      { to: '/cms/news', label: 'اخبار', icon: 'news', permission: 'manage_cms' },
      { to: '/cms/announcements', label: 'اطلاعیه‌ها', icon: 'megaphone', permission: 'manage_cms' },
      { to: '/cms/events', label: 'رویدادها', icon: 'calendar', permission: 'manage_cms' },
      { to: '/cms/gallery', label: 'گالری', icon: 'image', permission: 'manage_gallery' },
      { to: '/cms/pages', label: 'صفحات ثابت', icon: 'file', permission: 'manage_cms' },
      { to: '/cms/settings', label: 'تنظیمات سایت', icon: 'settings', permission: 'manage_settings' },
      { to: '/cms/fonts', label: 'مدیریت فونت‌ها', icon: 'edit', permission: 'manage_settings' },
      { to: '/cms/seo', label: 'تنظیمات سئو', icon: 'search', permission: 'manage_settings' },
    ],
  },
  {
    section: 'وبلاگ و هوش مصنوعی',
    items: [
      { to: '/blog/categories', label: 'دسته‌بندی‌ها', icon: 'folder', permission: 'manage_blog' },
      { to: '/blog/tags', label: 'برچسب‌ها', icon: 'tag', permission: 'manage_blog' },
      { to: '/blog/articles', label: 'مقالات', icon: 'edit', permission: 'manage_blog' },
      { to: '/blog/topics', label: 'صف موضوعات', icon: 'brain', permission: 'manage_blog' },
      { to: '/blog/ai-settings', label: 'تنظیمات هوش مصنوعی', icon: 'robot', permission: 'manage_ai_settings' },
      { to: '/blog/ai-jobs', label: 'وظایف هوش مصنوعی', icon: 'bolt', permission: 'manage_ai_settings' },
      { to: '/ai-chat', label: 'گزارش‌گیر هوشمند', icon: 'chart', roles: ['organization_manager'] },
    ],
  },
  {
    section: 'سایر',
    items: [
      { to: '/notifications', label: 'اعلان‌ها', icon: 'bell' },
      { to: '/audit-logs', label: 'گزارش رویدادها', icon: 'receipt', permission: 'view_audit_log' },
      { to: '/profile', label: 'حساب کاربری من', icon: 'user' },
    ],
  },
]

export default function AdminLayout() {
  const { user, activeRoleSlug, hasPermission, hasRole, logout, switchRole } = useAuth()
  const navigate = useNavigate()
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [unreadCount, setUnreadCount] = useState(0)
  const [roleMenuOpen, setRoleMenuOpen] = useState(false)
  const [userMenuOpen, setUserMenuOpen] = useState(false)
  const pollRef = useRef(null)

  useEffect(() => {
    async function loadUnread() {
      try {
        const { data } = await api.get('/notifications/unread-count')
        setUnreadCount(data?.count || 0)
      } catch {
        // silently ignore - non-critical polling
      }
    }
    loadUnread()
    pollRef.current = setInterval(loadUnread, 30000)
    return () => clearInterval(pollRef.current)
  }, [])

  const isItemVisible = (item) => {
    if (item.permission && !hasPermission(item.permission)) return false
    if (item.roles && !item.roles.some((r) => hasRole(r))) return false
    return true
  }

  const handleLogout = async () => {
    await logout()
    navigate('/login')
  }

  const handleSwitchRole = async (roleId) => {
    setRoleMenuOpen(false)
    await switchRole(roleId)
    navigate('/')
  }

  const { logoUrl, siteName } = useSiteSettings()

  return (
    <div className="admin-shell">
      {sidebarOpen ? <div className="sidebar-backdrop" onClick={() => setSidebarOpen(false)} /> : null}
      <aside className={`sidebar${sidebarOpen ? ' open' : ''}`}>
        <div className="sidebar-brand">
          {logoUrl ? (
            <img src={logoUrl} alt={siteName} className="sidebar-brand-logo" />
          ) : (
            <div className="sidebar-brand-badge">ح</div>
          )}
          <div className="sidebar-brand-text">
            تشکل قرآنی
            <br />
            حافظان صادق
          </div>
        </div>
        <nav className="sidebar-nav">
          {NAV_ITEMS.map((group) => {
            const visibleItems = group.items.filter(isItemVisible)
            if (visibleItems.length === 0) return null
            return (
              <div key={group.section}>
                <div className="sidebar-section-label">{group.section}</div>
                {visibleItems.map((item) => (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    className={({ isActive }) => `sidebar-link${isActive ? ' active' : ''}`}
                    onClick={() => setSidebarOpen(false)}
                    end={item.to === '/'}
                  >
                    <Icon name={item.icon} size={17} />
                    <span>{item.label}</span>
                  </NavLink>
                ))}
              </div>
            )
          })}
        </nav>
      </aside>

      <div className="main-col">
        <header className="topbar">
          <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
            <button
              className="btn btn-outline btn-sm sidebar-toggle-btn"
              id="sidebar-toggle"
              aria-label="باز کردن منو"
              onClick={() => setSidebarOpen((s) => !s)}
            >
              <Icon name="menu" size={19} />
            </button>
            <span className="topbar-title">پنل مدیریت {siteName || 'تشکل قرآنی حافظان صادق'}</span>
          </div>
          <div className="topbar-right">
            {user?.roles?.length > 1 ? (
              <div className="dropdown">
                <button className="btn btn-outline btn-sm" onClick={() => setRoleMenuOpen((s) => !s)}>
                  نقش: {roleLabel(activeRoleSlug)} <Icon name="chevronDown" size={14} />
                </button>
                {roleMenuOpen ? (
                  <div className="dropdown-menu">
                    {user.roles.map((r) => (
                      <div key={r.id} className="dropdown-item" onClick={() => handleSwitchRole(r.id)}>
                        {roleLabel(r.slug)} {r.id === user.active_role_id ? <Icon name="check" size={14} /> : null}
                      </div>
                    ))}
                  </div>
                ) : null}
              </div>
            ) : null}

            <div
              className="notif-bell"
              onClick={() => navigate('/notifications')}
              title="اعلان‌ها"
            >
              <Icon name="bell" size={19} />
              {unreadCount > 0 ? <span className="notif-badge">{unreadCount > 99 ? '99+' : unreadCount}</span> : null}
            </div>

            <div className="dropdown">
              <button className="btn btn-outline btn-sm" onClick={() => setUserMenuOpen((s) => !s)}>
                {user ? `${user.first_name} ${user.last_name}` : ''} <Icon name="chevronDown" size={14} />
              </button>
              {userMenuOpen ? (
                <div className="dropdown-menu">
                  <div
                    className="dropdown-item"
                    onClick={() => {
                      setUserMenuOpen(false)
                      navigate('/profile')
                    }}
                  >
                    <Icon name="user" size={15} /> حساب کاربری من
                  </div>
                  <div className="dropdown-item" onClick={handleLogout}>
                    <Icon name="logout" size={15} /> خروج از حساب
                  </div>
                </div>
              ) : null}
            </div>
          </div>
        </header>

        <main className="page-content">
          <Outlet />
        </main>
      </div>
    </div>
  )
}
