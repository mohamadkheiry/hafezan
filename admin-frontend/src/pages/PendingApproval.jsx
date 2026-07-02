import { useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import Icon from '../components/Icon'

export default function PendingApproval() {
  const { logout, user } = useAuth()
  const navigate = useNavigate()

  const handleLogout = async () => {
    await logout()
    navigate('/login')
  }

  return (
    <div className="centered-page">
      <div className="auth-card" style={{ textAlign: 'center' }}>
        <div style={{ marginBottom: 12, color: 'var(--color-accent)' }}>
          <Icon name="pending" size={44} />
        </div>
        <h2 style={{ color: 'var(--color-primary-dark)' }}>در انتظار تایید</h2>
        <p style={{ color: 'var(--color-text-muted)' }}>
          {user ? `${user.first_name} ${user.last_name} عزیز، ` : ''}
          ثبت‌نام شما با موفقیت انجام شد و در حال حاضر در انتظار تایید مسئول شعبه یا مسئول تشکل است. پس از تایید،
          می‌توانید از امکانات پنل استفاده کنید.
        </p>
        <button className="btn btn-outline" onClick={handleLogout}>
          خروج از حساب
        </button>
      </div>
    </div>
  )
}
