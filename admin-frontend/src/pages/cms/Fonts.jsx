import { useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import Icon from '../../components/Icon'
import ConfirmDialog from '../../components/ConfirmDialog'
import SearchableSelect from '../../components/SearchableSelect'

const LOCALE_KEYS = [
  { key: 'font_family_default', label: 'فونت پیش‌فرض کل سیستم' },
  { key: 'font_family_fa', label: 'فونت زبان فارسی' },
  { key: 'font_family_en', label: 'فونت زبان انگلیسی' },
  { key: 'font_family_ar', label: 'فونت زبان عربی' },
]

export default function Fonts() {
  const [fonts, setFonts] = useState([])
  const [assign, setAssign] = useState({})
  const [loading, setLoading] = useState(true)
  const [label, setLabel] = useState('')
  const [file, setFile] = useState(null)
  const [uploading, setUploading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [confirmId, setConfirmId] = useState(null)

  const load = async () => {
    setLoading(true)
    try {
      const [fontsRes, settingsRes] = await Promise.all([api.get('/fonts'), api.get('/settings')])
      setFonts(fontsRes.data || [])
      const s = settingsRes.data || {}
      const a = {}
      LOCALE_KEYS.forEach((k) => { a[k.key] = s[k.key] || '' })
      setAssign(a)
    } catch {
      setError('بارگذاری فونت‌ها با خطا مواجه شد.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => { load() }, [])

  const handleUpload = async (e) => {
    e.preventDefault()
    setError(''); setNotice('')
    if (!label.trim() || !file) {
      setError('نام فونت و فایل هر دو الزامی هستند.')
      return
    }
    const fd = new FormData()
    fd.append('label', label.trim())
    fd.append('file', file)
    setUploading(true)
    try {
      await api.post('/fonts', fd)
      setLabel(''); setFile(null)
      setNotice('فونت با موفقیت بارگذاری شد. برای اعمال، صفحه را تازه‌سازی کنید.')
      await load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'بارگذاری فونت ناموفق بود.')
    } finally {
      setUploading(false)
    }
  }

  const handleDelete = async () => {
    const id = confirmId
    setConfirmId(null)
    try {
      await api.delete(`/fonts/${id}`)
      setNotice('فونت حذف شد.')
      await load()
    } catch {
      setError('حذف فونت ناموفق بود.')
    }
  }

  const saveAssignments = async () => {
    setSaving(true); setError(''); setNotice('')
    try {
      await api.put('/settings', assign)
      setNotice('تنظیمات فونت ذخیره شد. برای مشاهده‌ی تغییرات، صفحه را تازه‌سازی کنید.')
    } catch {
      setError('ذخیره تنظیمات ناموفق بود.')
    } finally {
      setSaving(false)
    }
  }

  const options = fonts.map((f) => f.css_family)

  return (
    <div className="page">
      <div className="page-head">
        <h1><Icon name="edit" size={22} /> مدیریت فونت‌ها</h1>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}
      {notice ? <div className="alert alert-success">{notice}</div> : null}

      <div className="card">
        <div className="card-header"><h3>بارگذاری فونت جدید</h3></div>
        <p className="text-muted" style={{ marginTop: 0 }}>
          فرمت‌های مجاز: woff2, woff, ttf, otf (حداکثر ۸ مگابایت). فونت‌های تجاری مانند B Nazanin و B Yekan
          را می‌توانید با نسخه‌ی مجاز خودتان اینجا بارگذاری کنید.
        </p>
        <form onSubmit={handleUpload} className="inline-form">
          <div className="form-field">
            <label>نام نمایشی فونت</label>
            <input className="form-control" value={label} onChange={(e) => setLabel(e.target.value)} placeholder="مثلا: بی نازنین" />
          </div>
          <div className="form-field">
            <label>فایل فونت</label>
            <input type="file" className="form-control" accept=".woff2,.woff,.ttf,.otf" onChange={(e) => setFile(e.target.files?.[0] || null)} />
          </div>
          <button type="submit" className="btn btn-primary" disabled={uploading}>
            <Icon name="upload" size={16} /> {uploading ? 'در حال بارگذاری...' : 'بارگذاری'}
          </button>
        </form>
      </div>

      <div className="card">
        <div className="card-header"><h3>فونت‌های بارگذاری‌شده</h3></div>
        {loading ? (
          <p className="text-muted">در حال بارگذاری...</p>
        ) : fonts.length === 0 ? (
          <p className="text-muted">هنوز فونتی بارگذاری نشده است.</p>
        ) : (
          <table className="data-table">
            <thead><tr><th>نام</th><th>پیش‌نمایش</th><th>فرمت</th><th></th></tr></thead>
            <tbody>
              {fonts.map((f) => (
                <tr key={f.id}>
                  <td>{f.label}</td>
                  <td style={{ fontFamily: `'${f.css_family}'`, fontSize: 20 }}>حافظان صادق ۱۲۳ ABC</td>
                  <td>{f.format}</td>
                  <td>
                    <button className="btn btn-outline btn-sm btn-danger" onClick={() => setConfirmId(f.id)}>
                      <Icon name="trash" size={15} />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>

      <div className="card">
        <div className="card-header"><h3>اختصاص فونت به زبان‌ها</h3></div>
        <p className="text-muted" style={{ marginTop: 0 }}>
          برای هر مورد می‌توانید یکی از فونت‌های بارگذاری‌شده را انتخاب کنید. اگر خالی بگذارید، فونت پیش‌فرض استفاده می‌شود.
        </p>
        {LOCALE_KEYS.map((k) => (
          <div className="form-field" key={k.key}>
            <label>{k.label}</label>
            <SearchableSelect
              value={assign[k.key] || ''}
              onChange={(v) => setAssign((a) => ({ ...a, [k.key]: v }))}
              emptyLabel="— پیش‌فرض —"
              options={options.map((o) => ({ value: o, label: o }))}
            />
          </div>
        ))}
        <button className="btn btn-primary" onClick={saveAssignments} disabled={saving}>
          {saving ? 'در حال ذخیره...' : 'ذخیره تنظیمات فونت'}
        </button>
      </div>

      <ConfirmDialog
        open={confirmId !== null}
        title="حذف فونت"
        message="آیا از حذف این فونت مطمئن هستید؟"
        onConfirm={handleDelete}
        onCancel={() => setConfirmId(null)}
      />
    </div>
  )
}
