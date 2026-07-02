import { useCallback, useEffect, useImperativeHandle, useState, forwardRef } from 'react'
import api from '../api/client'
import Icon from './Icon'

/**
 * ویجت کپچای تصویری. تصویر و توکن را از GET /captcha می‌گیرد.
 * مقدار واردشده و توکن از طریق ref (getValue) یا onChange در دسترس والد قرار می‌گیرد.
 * اگر کپچا در سرور غیرفعال باشد، چیزی نمایش داده نمی‌شود.
 */
const CaptchaField = forwardRef(function CaptchaField({ value, onChange, error }, ref) {
  const [image, setImage] = useState(null)
  const [token, setToken] = useState(null)
  const [enabled, setEnabled] = useState(true)
  const [loading, setLoading] = useState(false)

  const refresh = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await api.get('/captcha')
      if (data && data.enabled === false) {
        setEnabled(false)
        setToken(null)
        setImage(null)
      } else {
        setEnabled(true)
        setToken(data.token)
        setImage(data.image)
      }
      if (onChange) onChange({ value: '', token: data?.token || null })
    } catch {
      setEnabled(false)
    } finally {
      setLoading(false)
    }
  }, [onChange])

  useEffect(() => {
    refresh()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  useImperativeHandle(ref, () => ({ refresh, isEnabled: () => enabled, getToken: () => token }))

  if (!enabled) return null

  return (
    <div className="form-field">
      <label>کد امنیتی</label>
      <div className="captcha-row">
        <div className="captcha-image">
          {image ? <img src={image} alt="کد امنیتی" /> : <span className="captcha-loading">…</span>}
        </div>
        <button type="button" className="btn btn-outline btn-sm captcha-refresh" onClick={refresh} disabled={loading} title="تصویر جدید">
          <Icon name="bolt" size={16} />
        </button>
      </div>
      <input
        type="text"
        inputMode="latin"
        autoComplete="off"
        className={`form-control${error ? ' invalid' : ''}`}
        placeholder="کد داخل تصویر را وارد کنید"
        value={value || ''}
        onChange={(e) => onChange && onChange({ value: e.target.value, token })}
      />
      {error ? <span className="field-error">{error}</span> : null}
    </div>
  )
})

export default CaptchaField
