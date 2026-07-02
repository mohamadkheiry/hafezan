import { useRef, useState } from 'react'
import api, { ApiError } from '../api/client'
import Icon from './Icon'

/**
 * فیلد تصویر کاور برای خبر/اطلاعیه/رویداد/مقاله: کاربر یا از سیستم خودش آپلود می‌کند
 * یا آدرس (لینک) تصویر را وارد می‌کند. در هر دو حالت نتیجه یک media_id واقعی است که
 * از طریق onChange(mediaId, url) به فرم والد بازگردانده می‌شود.
 */
export default function CoverImageField({ label = 'تصویر کاور', url, onChange, error }) {
  const [mode, setMode] = useState('upload') // 'upload' | 'link'
  const [linkValue, setLinkValue] = useState('')
  const [busy, setBusy] = useState(false)
  const [localError, setLocalError] = useState('')
  const inputRef = useRef(null)

  const handleFile = async (file) => {
    if (!file) return
    setBusy(true)
    setLocalError('')
    try {
      const fd = new FormData()
      fd.append('file', file)
      const res = await api.post('/media/upload', fd)
      onChange?.(res.data.id, res.data.url)
    } catch (err) {
      setLocalError(err instanceof ApiError ? err.message : 'بارگذاری تصویر ناموفق بود.')
    } finally {
      setBusy(false)
    }
  }

  const handleImportUrl = async () => {
    if (!linkValue.trim()) return
    setBusy(true)
    setLocalError('')
    try {
      const res = await api.post('/media/import-from-url', { url: linkValue.trim() })
      onChange?.(res.data.id, res.data.url)
      setLinkValue('')
    } catch (err) {
      setLocalError(err instanceof ApiError ? err.message : 'دریافت تصویر از لینک ناموفق بود.')
    } finally {
      setBusy(false)
    }
  }

  const clear = () => {
    onChange?.(null, null)
  }

  return (
    <div className="form-field cover-image-field">
      <label>{label}</label>

      {url ? (
        <div className="cover-preview">
          <img src={url} alt="پیش‌نمایش کاور" />
          <button type="button" className="btn btn-outline btn-sm btn-danger" onClick={clear} title="حذف تصویر">
            <Icon name="trash" size={14} /> حذف تصویر
          </button>
        </div>
      ) : (
        <>
          <div className="cover-mode-tabs">
            <button
              type="button"
              className={`chip-tab${mode === 'upload' ? ' is-active' : ''}`}
              onClick={() => setMode('upload')}
            >
              <Icon name="upload" size={14} /> آپلود از سیستم
            </button>
            <button
              type="button"
              className={`chip-tab${mode === 'link' ? ' is-active' : ''}`}
              onClick={() => setMode('link')}
            >
              <Icon name="link" size={14} /> از طریق لینک
            </button>
          </div>

          {mode === 'upload' ? (
            <div
              className="file-drop"
              onClick={() => inputRef.current?.click()}
              onDragOver={(e) => e.preventDefault()}
              onDrop={(e) => {
                e.preventDefault()
                handleFile(e.dataTransfer.files?.[0])
              }}
            >
              {busy ? 'در حال بارگذاری...' : 'برای انتخاب تصویر کلیک کنید یا فایل را اینجا رها کنید'}
              <input
                ref={inputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                style={{ display: 'none' }}
                onChange={(e) => handleFile(e.target.files?.[0])}
              />
            </div>
          ) : (
            <div className="cover-link-row">
              <input
                type="url"
                className="form-control"
                placeholder="https://example.com/image.jpg"
                value={linkValue}
                onChange={(e) => setLinkValue(e.target.value)}
                disabled={busy}
              />
              <button type="button" className="btn btn-primary btn-sm" onClick={handleImportUrl} disabled={busy || !linkValue.trim()}>
                {busy ? 'در حال دریافت...' : 'دریافت تصویر'}
              </button>
            </div>
          )}
        </>
      )}

      {localError ? <span className="field-error">{localError}</span> : null}
      {error ? <span className="field-error">{error}</span> : null}
    </div>
  )
}
