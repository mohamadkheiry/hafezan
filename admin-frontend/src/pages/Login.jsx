import { useRef, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { ApiError } from '../api/client'
import CaptchaField from '../components/CaptchaField'

export default function Login() {
  const { login } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [username, setUsername] = useState('')
  const [password, setPassword] = useState('')
  const [captcha, setCaptcha] = useState({ value: '', token: null })
  const captchaRef = useRef(null)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    setFieldErrors({})
    if (!username.trim() || !password.trim()) {
      setError('نام کاربری و رمز عبور الزامی است.')
      return
    }
    setSubmitting(true)
    try {
      const data = await login(username.trim(), password, captcha)
      if (data.pending_approval) {
        navigate('/pending-approval')
      } else {
        const dest = location.state?.from?.pathname || '/'
        navigate(dest, { replace: true })
      }
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message || 'ورود ناموفق بود.')
        setFieldErrors(err.errors || {})
      } else {
        setError('خطای ناشناخته‌ای رخ داد.')
      }
      // پس از هر تلاش ناموفق، کپچای جدید بارگذاری شود
      if (captchaRef.current) captchaRef.current.refresh()
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="centered-page">
      <div className="auth-card">
        <div className="auth-logo">
          <div className="badge-circle">ح</div>
        </div>
        <div className="auth-title">تشکل قرآنی حافظان صادق</div>
        <div className="auth-subtitle">ورود به پنل مدیریت</div>

        {error ? <div className="alert alert-danger">{error}</div> : null}

        <form onSubmit={handleSubmit}>
          <div className="form-field">
            <label htmlFor="username">نام کاربری</label>
            <input
              id="username"
              className={`form-control${fieldErrors.username ? ' invalid' : ''}`}
              value={username}
              onChange={(e) => setUsername(e.target.value)}
              autoComplete="username"
            />
            {fieldErrors.username ? <span className="field-error">{fieldErrors.username[0]}</span> : null}
          </div>
          <div className="form-field">
            <label htmlFor="password">رمز عبور</label>
            <input
              id="password"
              type="password"
              className={`form-control${fieldErrors.password ? ' invalid' : ''}`}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              autoComplete="current-password"
            />
            {fieldErrors.password ? <span className="field-error">{fieldErrors.password[0]}</span> : null}
          </div>
          <CaptchaField
            ref={captchaRef}
            value={captcha.value}
            onChange={setCaptcha}
            error={fieldErrors.captcha?.[0]}
          />
          <button type="submit" className="btn btn-primary btn-block" disabled={submitting}>
            {submitting ? 'در حال ورود...' : 'ورود'}
          </button>
        </form>

        <div style={{ textAlign: 'center', marginTop: 16, fontSize: 13 }}>
          حساب کاربری ندارید؟ <Link to="/register">ثبت‌نام کنید</Link>
        </div>
      </div>
    </div>
  )
}
