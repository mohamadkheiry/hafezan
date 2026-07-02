import { useEffect, useState } from 'react'
import api, { ApiError } from '../api/client'
import FormField, { TextInput, Textarea } from '../components/FormField'
import FileUploadField from '../components/FileUploadField'
import StatusBadge from '../components/StatusBadge'
import LoadingSpinner from '../components/LoadingSpinner'
import EmptyState from '../components/EmptyState'
import SearchableSelect from '../components/SearchableSelect'
import { roleLabel } from '../constants/roles'
import { toJalaliString } from '../utils/jalali'

const emptyEditForm = {
  father_name: '',
  marital_status: '',
  education: '',
  residence_place: '',
  address: '',
  instagram: '',
  telegram: '',
  whatsapp: '',
  memorization_background: '',
}

export default function Profile() {
  const [profile, setProfile] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState('')

  const [editForm, setEditForm] = useState(emptyEditForm)
  const [editSubmitting, setEditSubmitting] = useState(false)
  const [editError, setEditError] = useState('')
  const [editSuccess, setEditSuccess] = useState('')
  const [editFieldErrors, setEditFieldErrors] = useState({})

  const [pwForm, setPwForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [pwSubmitting, setPwSubmitting] = useState(false)
  const [pwError, setPwError] = useState('')
  const [pwSuccess, setPwSuccess] = useState('')
  const [pwFieldErrors, setPwFieldErrors] = useState({})

  const [tajweedFile, setTajweedFile] = useState(null)
  const [audioSubmitting, setAudioSubmitting] = useState(false)
  const [audioError, setAudioError] = useState('')
  const [audioSuccess, setAudioSuccess] = useState('')
  const [audioFieldErrors, setAudioFieldErrors] = useState({})

  const loadProfile = async () => {
    setLoading(true)
    setLoadError('')
    try {
      const { data } = await api.get('/profile')
      setProfile(data)
      const social = data.social_links || {}
      setEditForm({
        father_name: data.father_name || '',
        marital_status: data.marital_status || '',
        education: data.education || '',
        residence_place: data.residence_place || '',
        address: data.address || '',
        instagram: social.instagram || '',
        telegram: social.telegram || '',
        whatsapp: social.whatsapp || '',
        memorization_background: data.memorization_background || '',
      })
    } catch (err) {
      if (err instanceof ApiError) {
        setLoadError(err.message || 'خطا در بارگذاری اطلاعات پروفایل.')
      } else {
        setLoadError('خطا در بارگذاری اطلاعات پروفایل.')
      }
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    loadProfile()
  }, [])

  const handleEditChange = (e) => {
    const { name, value } = e.target
    setEditForm((f) => ({ ...f, [name]: value }))
  }

  const handleEditSubmit = async (e) => {
    e.preventDefault()
    setEditError('')
    setEditSuccess('')
    setEditFieldErrors({})

    const socialLinks = {}
    if (editForm.instagram.trim()) socialLinks.instagram = editForm.instagram.trim()
    if (editForm.telegram.trim()) socialLinks.telegram = editForm.telegram.trim()
    if (editForm.whatsapp.trim()) socialLinks.whatsapp = editForm.whatsapp.trim()

    const payload = {
      father_name: editForm.father_name.trim() || null,
      marital_status: editForm.marital_status || null,
      education: editForm.education.trim() || null,
      residence_place: editForm.residence_place.trim() || null,
      address: editForm.address.trim() || null,
      social_links: Object.keys(socialLinks).length > 0 ? socialLinks : null,
      memorization_background: editForm.memorization_background.trim() || null,
    }

    setEditSubmitting(true)
    try {
      await api.put('/profile', payload)
      setEditSuccess('پروفایل با موفقیت به‌روزرسانی شد.')
      await loadProfile()
    } catch (err) {
      if (err instanceof ApiError) {
        setEditError(err.message || 'به‌روزرسانی پروفایل ناموفق بود.')
        setEditFieldErrors(err.errors || {})
      } else {
        setEditError('خطای ناشناخته‌ای رخ داد.')
      }
    } finally {
      setEditSubmitting(false)
    }
  }

  const handlePwChange = (e) => {
    const { name, value } = e.target
    setPwForm((f) => ({ ...f, [name]: value }))
  }

  const handlePwSubmit = async (e) => {
    e.preventDefault()
    setPwError('')
    setPwSuccess('')
    setPwFieldErrors({})

    if (!pwForm.current_password || !pwForm.password || !pwForm.password_confirmation) {
      setPwError('لطفا همه فیلدهای رمز عبور را تکمیل کنید.')
      return
    }
    if (pwForm.password.length < 8) {
      setPwFieldErrors({ password: ['رمز عبور باید حداقل ۸ کاراکتر باشد.'] })
      setPwError('لطفا خطاهای فرم را برطرف کنید.')
      return
    }
    if (pwForm.password !== pwForm.password_confirmation) {
      setPwFieldErrors({ password_confirmation: ['تکرار رمز عبور با رمز عبور مطابقت ندارد.'] })
      setPwError('لطفا خطاهای فرم را برطرف کنید.')
      return
    }

    setPwSubmitting(true)
    try {
      await api.post('/auth/change-password', {
        current_password: pwForm.current_password,
        password: pwForm.password,
        password_confirmation: pwForm.password_confirmation,
      })
      setPwSuccess('رمز عبور با موفقیت تغییر یافت.')
      setPwForm({ current_password: '', password: '', password_confirmation: '' })
    } catch (err) {
      if (err instanceof ApiError) {
        setPwError(err.message || 'تغییر رمز عبور ناموفق بود.')
        setPwFieldErrors(err.errors || {})
      } else {
        setPwError('خطای ناشناخته‌ای رخ داد.')
      }
    } finally {
      setPwSubmitting(false)
    }
  }

  const handleAudioSubmit = async (e) => {
    e.preventDefault()
    setAudioError('')
    setAudioSuccess('')
    setAudioFieldErrors({})

    if (!tajweedFile) {
      setAudioError('لطفا یک فایل صوتی انتخاب کنید.')
      return
    }

    const fd = new FormData()
    fd.append('tajweed_audio', tajweedFile)

    setAudioSubmitting(true)
    try {
      await api.post('/profile/tajweed-audio', fd)
      setAudioSuccess('فایل صوتی تجوید با موفقیت بارگذاری شد.')
      setTajweedFile(null)
      await loadProfile()
    } catch (err) {
      if (err instanceof ApiError) {
        setAudioError(err.message || 'بارگذاری فایل صوتی ناموفق بود.')
        setAudioFieldErrors(err.errors || {})
      } else {
        setAudioError('خطای ناشناخته‌ای رخ داد.')
      }
    } finally {
      setAudioSubmitting(false)
    }
  }

  if (loading) return <LoadingSpinner label="در حال بارگذاری پروفایل..." />
  if (loadError) return <div className="alert alert-danger">{loadError}</div>
  if (!profile) return <EmptyState title="اطلاعات پروفایل یافت نشد." />

  return (
    <div>
      <div className="card">
        <div className="card-header">
          <h2>حساب کاربری من</h2>
          <StatusBadge status={profile.status} />
        </div>

        <div className="form-grid" style={{ marginBottom: 8 }}>
          <div className="form-field">
            <label>نام کاربری</label>
            <div>{profile.username}</div>
          </div>
          <div className="form-field">
            <label>نام و نام خانوادگی</label>
            <div>
              {profile.first_name} {profile.last_name}
            </div>
          </div>
          <div className="form-field">
            <label>شماره موبایل</label>
            <div dir="ltr" style={{ textAlign: 'right' }}>
              {profile.mobile}
            </div>
          </div>
          <div className="form-field">
            <label>ملیت</label>
            <div>{profile.nationality === 'iranian' ? 'ایرانی' : 'غیر ایرانی'}</div>
          </div>
          {profile.nationality === 'iranian' ? (
            <div className="form-field">
              <label>کد ملی</label>
              <div dir="ltr" style={{ textAlign: 'right' }}>
                {profile.national_id || '-'}
              </div>
            </div>
          ) : (
            <div className="form-field">
              <label>کد فیدا</label>
              <div dir="ltr" style={{ textAlign: 'right' }}>
                {profile.fida_code || '-'}
              </div>
            </div>
          )}
          <div className="form-field">
            <label>جنسیت</label>
            <div>{profile.gender === 'male' ? 'مرد' : profile.gender === 'female' ? 'زن' : '-'}</div>
          </div>
          <div className="form-field">
            <label>تاریخ تولد</label>
            <div>{profile.birth_date_jalali || (profile.birth_date ? toJalaliString(profile.birth_date) : '-')}</div>
          </div>
          <div className="form-field">
            <label>نقش‌ها</label>
            <div>{(profile.roles || []).map((r) => roleLabel(r.slug)).join('، ') || '-'}</div>
          </div>
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>ویرایش اطلاعات</h3>
        </div>
        {editError ? <div className="alert alert-danger">{editError}</div> : null}
        {editSuccess ? <div className="alert alert-success">{editSuccess}</div> : null}
        <form onSubmit={handleEditSubmit}>
          <div className="form-grid">
            <FormField label="نام پدر" htmlFor="father_name" error={editFieldErrors.father_name?.[0]}>
              <TextInput id="father_name" name="father_name" value={editForm.father_name} onChange={handleEditChange} invalid={!!editFieldErrors.father_name} />
            </FormField>
            <FormField label="وضعیت تاهل" htmlFor="marital_status" error={editFieldErrors.marital_status?.[0]}>
              <SearchableSelect
                id="marital_status"
                value={editForm.marital_status}
                onChange={(v) => handleEditChange({ target: { name: 'marital_status', value: v } })}
                invalid={!!editFieldErrors.marital_status}
                emptyLabel="انتخاب کنید"
                options={[
                  { value: 'single', label: 'مجرد' },
                  { value: 'married', label: 'متاهل' },
                ]}
              />
            </FormField>
            <FormField label="تحصیلات" htmlFor="education" error={editFieldErrors.education?.[0]}>
              <TextInput id="education" name="education" value={editForm.education} onChange={handleEditChange} invalid={!!editFieldErrors.education} />
            </FormField>
            <FormField label="محل سکونت" htmlFor="residence_place" error={editFieldErrors.residence_place?.[0]}>
              <TextInput id="residence_place" name="residence_place" value={editForm.residence_place} onChange={handleEditChange} invalid={!!editFieldErrors.residence_place} />
            </FormField>
          </div>
          <FormField label="آدرس" htmlFor="address" error={editFieldErrors.address?.[0]}>
            <Textarea id="address" name="address" value={editForm.address} onChange={handleEditChange} invalid={!!editFieldErrors.address} />
          </FormField>
          <FormField label="سابقه حفظ قرآن" htmlFor="memorization_background" error={editFieldErrors.memorization_background?.[0]}>
            <Textarea id="memorization_background" name="memorization_background" value={editForm.memorization_background} onChange={handleEditChange} invalid={!!editFieldErrors.memorization_background} />
          </FormField>

          <div className="form-section-title" style={{ marginTop: 20 }}>شبکه‌های اجتماعی</div>
          <div className="form-grid">
            <FormField label="اینستاگرام" htmlFor="instagram">
              <TextInput id="instagram" name="instagram" value={editForm.instagram} onChange={handleEditChange} dir="ltr" style={{ textAlign: 'right' }} />
            </FormField>
            <FormField label="تلگرام" htmlFor="telegram">
              <TextInput id="telegram" name="telegram" value={editForm.telegram} onChange={handleEditChange} dir="ltr" style={{ textAlign: 'right' }} />
            </FormField>
            <FormField label="واتساپ" htmlFor="whatsapp">
              <TextInput id="whatsapp" name="whatsapp" value={editForm.whatsapp} onChange={handleEditChange} dir="ltr" style={{ textAlign: 'right' }} />
            </FormField>
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={editSubmitting}>
              {editSubmitting ? 'در حال ذخیره...' : 'ذخیره تغییرات'}
            </button>
          </div>
        </form>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>تغییر رمز عبور</h3>
        </div>
        {pwError ? <div className="alert alert-danger">{pwError}</div> : null}
        {pwSuccess ? <div className="alert alert-success">{pwSuccess}</div> : null}
        <form onSubmit={handlePwSubmit}>
          <div className="form-grid">
            <FormField label="رمز عبور فعلی" htmlFor="current_password" required error={pwFieldErrors.current_password?.[0]}>
              <TextInput
                id="current_password"
                type="password"
                name="current_password"
                value={pwForm.current_password}
                onChange={handlePwChange}
                invalid={!!pwFieldErrors.current_password}
                autoComplete="current-password"
              />
            </FormField>
            <FormField label="رمز عبور جدید" htmlFor="password" required error={pwFieldErrors.password?.[0]} hint="حداقل ۸ کاراکتر شامل حروف بزرگ، کوچک و عدد">
              <TextInput
                id="password"
                type="password"
                name="password"
                value={pwForm.password}
                onChange={handlePwChange}
                invalid={!!pwFieldErrors.password}
                autoComplete="new-password"
              />
            </FormField>
            <FormField label="تکرار رمز عبور جدید" htmlFor="password_confirmation" required error={pwFieldErrors.password_confirmation?.[0]}>
              <TextInput
                id="password_confirmation"
                type="password"
                name="password_confirmation"
                value={pwForm.password_confirmation}
                onChange={handlePwChange}
                invalid={!!pwFieldErrors.password_confirmation}
                autoComplete="new-password"
              />
            </FormField>
          </div>
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={pwSubmitting}>
              {pwSubmitting ? 'در حال تغییر...' : 'تغییر رمز عبور'}
            </button>
          </div>
        </form>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>بازآپلود فایل صوتی تجوید</h3>
        </div>
        {audioError ? <div className="alert alert-danger">{audioError}</div> : null}
        {audioSuccess ? <div className="alert alert-success">{audioSuccess}</div> : null}
        {profile.tajweed_audio_url ? (
          <div style={{ marginBottom: 14 }}>
            <div className="hint" style={{ marginBottom: 6 }}>فایل صوتی فعلی:</div>
            <audio controls src={profile.tajweed_audio_url} style={{ width: '100%' }} />
          </div>
        ) : (
          <div className="alert alert-info">تا کنون فایل صوتی تجوید بارگذاری نشده است.</div>
        )}
        <form onSubmit={handleAudioSubmit}>
          <FileUploadField
            id="tajweed_audio_reupload"
            label="فایل صوتی جدید"
            accept="audio/*"
            hint="برای جایگزینی فایل صوتی تجوید فعلی، فایل جدید را انتخاب کنید."
            error={audioFieldErrors.tajweed_audio?.[0]}
            onChange={setTajweedFile}
            existingUrl={profile.tajweed_audio_url}
            existingLabel="فایل فعلی"
          />
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={audioSubmitting}>
              {audioSubmitting ? 'در حال بارگذاری...' : 'بارگذاری فایل صوتی'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
