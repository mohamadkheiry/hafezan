import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api, { ApiError } from '../api/client'
import FormField, { TextInput, Textarea } from '../components/FormField'
import FileUploadField from '../components/FileUploadField'
import JalaliDatePicker from '../components/JalaliDatePicker'
import Icon from '../components/Icon'
import CaptchaField from '../components/CaptchaField'
import SearchableSelect from '../components/SearchableSelect'

const USERNAME_PATTERN = /^[a-zA-Z0-9_.]{4,30}$/
const MOBILE_PATTERN = /^[0-9+]{8,15}$/

const initialForm = {
  username: '',
  password: '',
  password_confirmation: '',
  first_name: '',
  last_name: '',
  mobile: '',
  nationality: 'iranian',
  national_id: '',
  fida_code: '',
  gender: '',
  father_name: '',
  birth_date: '',
  marital_status: '',
  education: '',
  residence_place: '',
  address: '',
  instagram: '',
  telegram: '',
  whatsapp: '',
  memorization_background: '',
  branch_id: '',
}

export default function Register() {
  const navigate = useNavigate()
  const [form, setForm] = useState(initialForm)
  const [tajweedFile, setTajweedFile] = useState(null)
  const [branches, setBranches] = useState([])
  const [branchesLoading, setBranchesLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState(false)
  const [fieldErrors, setFieldErrors] = useState({})
  const [captcha, setCaptcha] = useState({ value: '', token: null })
  const captchaRef = useRef(null)

  useEffect(() => {
    let mounted = true
    ;(async () => {
      try {
        const { data } = await api.get('/public/branches')
        if (mounted) setBranches(Array.isArray(data) ? data : [])
      } catch {
        if (mounted) setBranches([])
      } finally {
        if (mounted) setBranchesLoading(false)
      }
    })()
    return () => {
      mounted = false
    }
  }, [])

  const setField = (name, value) => {
    setForm((f) => ({ ...f, [name]: value }))
  }

  const handleChange = (e) => {
    const { name, value } = e.target
    setField(name, value)
  }

  const validate = () => {
    const errors = {}
    if (!form.username.trim()) errors.username = ['نام کاربری الزامی است.']
    else if (!USERNAME_PATTERN.test(form.username.trim())) {
      errors.username = ['نام کاربری باید بین ۴ تا ۳۰ کاراکتر و شامل حروف انگلیسی، عدد، نقطه یا زیرخط باشد.']
    }

    if (!form.password) errors.password = ['رمز عبور الزامی است.']
    else if (form.password.length < 8) errors.password = ['رمز عبور باید حداقل ۸ کاراکتر باشد.']

    if (!form.password_confirmation) errors.password_confirmation = ['تکرار رمز عبور الزامی است.']
    else if (form.password && form.password !== form.password_confirmation) {
      errors.password_confirmation = ['تکرار رمز عبور با رمز عبور مطابقت ندارد.']
    }

    if (!form.first_name.trim()) errors.first_name = ['نام الزامی است.']
    if (!form.last_name.trim()) errors.last_name = ['نام خانوادگی الزامی است.']

    if (!form.mobile.trim()) errors.mobile = ['شماره موبایل الزامی است.']
    else if (!MOBILE_PATTERN.test(form.mobile.trim())) errors.mobile = ['شماره موبایل معتبر نیست.']

    if (form.nationality === 'iranian') {
      if (!form.national_id.trim()) errors.national_id = ['کد ملی الزامی است.']
    } else if (!form.fida_code.trim()) {
      errors.fida_code = ['کد فیدا الزامی است.']
    }

    if (!form.branch_id) errors.branch_id = ['انتخاب شعبه الزامی است.']

    if (!tajweedFile) errors.tajweed_audio = ['بارگذاری فایل صوتی تجوید الزامی است.']

    return errors
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    const errors = validate()
    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      setError('لطفا خطاهای فرم را برطرف کنید.')
      return
    }
    setFieldErrors({})

    const fd = new FormData()
    fd.append('username', form.username.trim())
    fd.append('password', form.password)
    fd.append('password_confirmation', form.password_confirmation)
    fd.append('first_name', form.first_name.trim())
    fd.append('last_name', form.last_name.trim())
    fd.append('mobile', form.mobile.trim())
    fd.append('nationality', form.nationality)
    if (form.nationality === 'iranian') {
      fd.append('national_id', form.national_id.trim())
    } else {
      fd.append('fida_code', form.fida_code.trim())
    }
    if (form.gender) fd.append('gender', form.gender)
    if (form.father_name.trim()) fd.append('father_name', form.father_name.trim())
    if (form.birth_date) fd.append('birth_date', form.birth_date)
    if (form.marital_status) fd.append('marital_status', form.marital_status)
    if (form.education.trim()) fd.append('education', form.education.trim())
    if (form.residence_place.trim()) fd.append('residence_place', form.residence_place.trim())
    if (form.address.trim()) fd.append('address', form.address.trim())

    const socialLinks = {}
    if (form.instagram.trim()) socialLinks.instagram = form.instagram.trim()
    if (form.telegram.trim()) socialLinks.telegram = form.telegram.trim()
    if (form.whatsapp.trim()) socialLinks.whatsapp = form.whatsapp.trim()
    if (Object.keys(socialLinks).length > 0) {
      fd.append('social_links', JSON.stringify(socialLinks))
    }

    if (form.memorization_background.trim()) {
      fd.append('memorization_background', form.memorization_background.trim())
    }
    fd.append('branch_id', form.branch_id)
    fd.append('tajweed_audio', tajweedFile)
    if (captcha.token) {
      fd.append('captcha', captcha.value)
      fd.append('captcha_token', captcha.token)
    }

    setSubmitting(true)
    try {
      await api.post('/register', fd)
      setSuccess(true)
      setTimeout(() => {
        navigate('/login?registered=1')
      }, 1800)
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message || 'ثبت‌نام ناموفق بود.')
        setFieldErrors(err.errors || {})
      } else {
        setError('خطای ناشناخته‌ای رخ داد.')
      }
      if (captchaRef.current) captchaRef.current.refresh()
    } finally {
      setSubmitting(false)
    }
  }

  if (success) {
    return (
      <div className="centered-page">
        <div className="auth-card" style={{ textAlign: 'center' }}>
          <div style={{ marginBottom: 12, color: 'var(--color-success)' }}>
            <Icon name="success" size={44} />
          </div>
          <h2 style={{ color: 'var(--color-primary-dark)' }}>ثبت‌نام با موفقیت انجام شد</h2>
          <p style={{ color: 'var(--color-text-muted)' }}>
            پس از تایید مسئول شعبه یا مسئول تشکل می‌توانید وارد شوید. در حال انتقال به صفحه ورود...
          </p>
        </div>
      </div>
    )
  }

  return (
    <div style={{ minHeight: '100vh', padding: '30px 20px', background: 'linear-gradient(160deg, var(--color-primary-dark), var(--color-primary))' }}>
      <div className="auth-card wide" style={{ margin: '0 auto' }}>
        <div className="auth-logo">
          <div className="badge-circle">ح</div>
        </div>
        <div className="auth-title">تشکل قرآنی حافظان صادق</div>
        <div className="auth-subtitle">ثبت‌نام قرآن‌آموز جدید</div>

        {error ? <div className="alert alert-danger">{error}</div> : null}

        <form onSubmit={handleSubmit}>
          <div className="form-section">
            <div className="form-section-title">اطلاعات حساب کاربری</div>
            <div className="form-grid">
              <FormField label="نام کاربری" htmlFor="username" required error={fieldErrors.username?.[0]} hint="۴ تا ۳۰ کاراکتر، فقط حروف انگلیسی، عدد، نقطه یا زیرخط">
                <TextInput
                  id="username"
                  name="username"
                  value={form.username}
                  onChange={handleChange}
                  invalid={!!fieldErrors.username}
                  autoComplete="username"
                />
              </FormField>
              <FormField label="رمز عبور" htmlFor="password" required error={fieldErrors.password?.[0]} hint="حداقل ۸ کاراکتر شامل حروف بزرگ، کوچک و عدد">
                <TextInput
                  id="password"
                  type="password"
                  name="password"
                  value={form.password}
                  onChange={handleChange}
                  invalid={!!fieldErrors.password}
                  autoComplete="new-password"
                />
              </FormField>
              <FormField label="تکرار رمز عبور" htmlFor="password_confirmation" required error={fieldErrors.password_confirmation?.[0]}>
                <TextInput
                  id="password_confirmation"
                  type="password"
                  name="password_confirmation"
                  value={form.password_confirmation}
                  onChange={handleChange}
                  invalid={!!fieldErrors.password_confirmation}
                  autoComplete="new-password"
                />
              </FormField>
            </div>
          </div>

          <div className="form-section">
            <div className="form-section-title">اطلاعات شخصی</div>
            <div className="form-grid">
              <FormField label="نام" htmlFor="first_name" required error={fieldErrors.first_name?.[0]}>
                <TextInput id="first_name" name="first_name" value={form.first_name} onChange={handleChange} invalid={!!fieldErrors.first_name} />
              </FormField>
              <FormField label="نام خانوادگی" htmlFor="last_name" required error={fieldErrors.last_name?.[0]}>
                <TextInput id="last_name" name="last_name" value={form.last_name} onChange={handleChange} invalid={!!fieldErrors.last_name} />
              </FormField>
              <FormField label="شماره موبایل" htmlFor="mobile" required error={fieldErrors.mobile?.[0]}>
                <TextInput id="mobile" name="mobile" value={form.mobile} onChange={handleChange} invalid={!!fieldErrors.mobile} dir="ltr" style={{ textAlign: 'right' }} />
              </FormField>
            </div>

            <FormField label="ملیت" required error={fieldErrors.nationality?.[0]}>
              <div className="radio-group">
                <label className="radio-option">
                  <input
                    type="radio"
                    name="nationality"
                    value="iranian"
                    checked={form.nationality === 'iranian'}
                    onChange={handleChange}
                  />
                  ایرانی
                </label>
                <label className="radio-option">
                  <input
                    type="radio"
                    name="nationality"
                    value="non_iranian"
                    checked={form.nationality === 'non_iranian'}
                    onChange={handleChange}
                  />
                  غیر ایرانی
                </label>
              </div>
            </FormField>

            <div className="form-grid">
              {form.nationality === 'iranian' ? (
                <FormField label="کد ملی" htmlFor="national_id" required error={fieldErrors.national_id?.[0]}>
                  <TextInput id="national_id" name="national_id" value={form.national_id} onChange={handleChange} invalid={!!fieldErrors.national_id} dir="ltr" style={{ textAlign: 'right' }} />
                </FormField>
              ) : (
                <FormField label="کد فیدا" htmlFor="fida_code" required error={fieldErrors.fida_code?.[0]}>
                  <TextInput id="fida_code" name="fida_code" value={form.fida_code} onChange={handleChange} invalid={!!fieldErrors.fida_code} dir="ltr" style={{ textAlign: 'right' }} />
                </FormField>
              )}

              <FormField label="جنسیت" htmlFor="gender" error={fieldErrors.gender?.[0]}>
                <SearchableSelect
                  id="gender"
                  value={form.gender}
                  onChange={(v) => handleChange({ target: { name: 'gender', value: v } })}
                  invalid={!!fieldErrors.gender}
                  emptyLabel="انتخاب کنید"
                  options={[
                    { value: 'male', label: 'مرد' },
                    { value: 'female', label: 'زن' },
                  ]}
                />
              </FormField>

              <FormField label="نام پدر" htmlFor="father_name" error={fieldErrors.father_name?.[0]}>
                <TextInput id="father_name" name="father_name" value={form.father_name} onChange={handleChange} invalid={!!fieldErrors.father_name} />
              </FormField>

              <FormField label="تاریخ تولد" htmlFor="birth_date" error={fieldErrors.birth_date?.[0]}>
                <JalaliDatePicker
                  id="birth_date"
                  value={form.birth_date}
                  onChange={(gregorian) => setField('birth_date', gregorian)}
                  invalid={!!fieldErrors.birth_date}
                />
              </FormField>

              <FormField label="وضعیت تاهل" htmlFor="marital_status" error={fieldErrors.marital_status?.[0]}>
                <SearchableSelect
                  id="marital_status"
                  value={form.marital_status}
                  onChange={(v) => handleChange({ target: { name: 'marital_status', value: v } })}
                  invalid={!!fieldErrors.marital_status}
                  emptyLabel="انتخاب کنید"
                  options={[
                    { value: 'single', label: 'مجرد' },
                    { value: 'married', label: 'متاهل' },
                  ]}
                />
              </FormField>
            </div>
          </div>

          <div className="form-section">
            <div className="form-section-title">تحصیلات و اقامت</div>
            <div className="form-grid">
              <FormField label="تحصیلات" htmlFor="education" error={fieldErrors.education?.[0]}>
                <TextInput id="education" name="education" value={form.education} onChange={handleChange} invalid={!!fieldErrors.education} />
              </FormField>
              <FormField label="محل سکونت" htmlFor="residence_place" error={fieldErrors.residence_place?.[0]}>
                <TextInput id="residence_place" name="residence_place" value={form.residence_place} onChange={handleChange} invalid={!!fieldErrors.residence_place} />
              </FormField>
            </div>
            <FormField label="آدرس" htmlFor="address" error={fieldErrors.address?.[0]}>
              <Textarea id="address" name="address" value={form.address} onChange={handleChange} invalid={!!fieldErrors.address} />
            </FormField>
            <FormField label="سابقه حفظ قرآن" htmlFor="memorization_background" error={fieldErrors.memorization_background?.[0]}>
              <Textarea id="memorization_background" name="memorization_background" value={form.memorization_background} onChange={handleChange} invalid={!!fieldErrors.memorization_background} />
            </FormField>
          </div>

          <div className="form-section">
            <div className="form-section-title">شبکه‌های اجتماعی</div>
            <div className="form-grid">
              <FormField label="اینستاگرام" htmlFor="instagram">
                <TextInput id="instagram" name="instagram" value={form.instagram} onChange={handleChange} dir="ltr" style={{ textAlign: 'right' }} />
              </FormField>
              <FormField label="تلگرام" htmlFor="telegram">
                <TextInput id="telegram" name="telegram" value={form.telegram} onChange={handleChange} dir="ltr" style={{ textAlign: 'right' }} />
              </FormField>
              <FormField label="واتساپ" htmlFor="whatsapp">
                <TextInput id="whatsapp" name="whatsapp" value={form.whatsapp} onChange={handleChange} dir="ltr" style={{ textAlign: 'right' }} />
              </FormField>
            </div>
          </div>

          <div className="form-section">
            <div className="form-section-title">انتخاب شعبه</div>
            <FormField label="شعبه" htmlFor="branch_id" required error={fieldErrors.branch_id?.[0]}>
              <SearchableSelect
                id="branch_id"
                value={form.branch_id}
                onChange={(v) => handleChange({ target: { name: 'branch_id', value: v } })}
                invalid={!!fieldErrors.branch_id}
                disabled={branchesLoading}
                placeholder={branchesLoading ? 'در حال بارگذاری...' : 'انتخاب کنید'}
                options={branches.map((b) => ({ value: b.id, label: b.name }))}
              />
            </FormField>
          </div>

          <div className="form-section">
            <div className="form-section-title">فایل صوتی تجوید (الزامی)</div>
            <FileUploadField
              id="tajweed_audio"
              label="فایل صوتی تجوید"
              accept="audio/*"
              required
              hint="لطفا یک فایل صوتی از تجوید خود بارگذاری کنید."
              error={fieldErrors.tajweed_audio?.[0]}
              onChange={setTajweedFile}
            />
          </div>

          <div className="form-section">
            <CaptchaField
              ref={captchaRef}
              value={captcha.value}
              onChange={setCaptcha}
              error={fieldErrors.captcha?.[0]}
            />
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting}>
              {submitting ? 'در حال ارسال...' : 'ثبت‌نام'}
            </button>
          </div>
        </form>

        <div style={{ textAlign: 'center', marginTop: 16, fontSize: 13 }}>
          حساب کاربری دارید؟ <Link to="/login">وارد شوید</Link>
        </div>
      </div>
    </div>
  )
}
