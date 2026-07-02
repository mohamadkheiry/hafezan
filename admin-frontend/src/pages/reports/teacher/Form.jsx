import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useParams, Link } from 'react-router-dom'
import api, { ApiError } from '../../../api/client'
import { useAuth } from '../../../context/AuthContext'
import FormField, { Select, TextInput, Textarea } from '../../../components/FormField'
import JalaliDatePicker from '../../../components/JalaliDatePicker'
import LoadingSpinner from '../../../components/LoadingSpinner'

const ATTENDANCE_OPTIONS = [
  { value: 'present', label: 'حاضر' },
  { value: 'excused_absence', label: 'غیبت موجه' },
  { value: 'unexcused_absence', label: 'غیبت غیرموجه' },
]

const emptyForm = {
  teacher_id: '',
  branch_id: '',
  report_date: '',
  attendance_status: 'present',
  memorized_pages: '',
  last_memorized_page: '',
  score: '',
  description: '',
  tafsir_audio_count: '',
  nahj_audio_count: '',
  meraj_audio_count: '',
  study_70min_status: false,
  studied_book_name: '',
}

export default function TeacherReportForm() {
  const { id } = useParams()
  const isEdit = !!id
  const navigate = useNavigate()
  const { user, hasRole } = useAuth()

  const [form, setForm] = useState(emptyForm)
  const [teachers, setTeachers] = useState([])
  const [branches, setBranches] = useState([])
  const [loading, setLoading] = useState(isEdit)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const isOrgManager = hasRole('organization_manager')
  const isManager = isOrgManager || hasRole('branch_manager')

  useEffect(() => {
    let mounted = true
    async function loadOptions() {
      try {
        const { data } = await api.get('/users', { role: 'teacher', per_page: 200 })
        if (mounted) setTeachers(data)
      } catch {
        // ignore - restricted roles may not have access to the full user list
      }
      if (isOrgManager) {
        try {
          const { data } = await api.get('/branches', { all: 1 })
          if (mounted) setBranches(data)
        } catch {
          // ignore
        }
      }
    }
    loadOptions()
    return () => {
      mounted = false
    }
  }, [isOrgManager])

  useEffect(() => {
    if (!isOrgManager && user?.branch_id && !isEdit) {
      setForm((f) => ({ ...f, branch_id: String(user.branch_id) }))
    }
    if (!isManager && user?.id && !isEdit) {
      setForm((f) => ({ ...f, teacher_id: String(user.id) }))
    }
  }, [isOrgManager, isManager, user, isEdit])

  const loadReport = useCallback(async () => {
    if (!isEdit) return
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get(`/teacher-reports/${id}`)
      setForm({
        teacher_id: String(data.teacher_id ?? ''),
        branch_id: String(data.branch_id ?? ''),
        report_date: data.report_date || '',
        attendance_status: data.attendance_status || 'present',
        memorized_pages: data.attendance_status === 'present' ? String(data.memorized_pages ?? '') : '',
        last_memorized_page: data.attendance_status === 'present' ? data.last_memorized_page || '' : '',
        score: data.score !== null && data.score !== undefined ? String(data.score) : '',
        description: data.description || '',
        tafsir_audio_count: String(data.tafsir_audio_count ?? 0),
        nahj_audio_count: String(data.nahj_audio_count ?? 0),
        meraj_audio_count: String(data.meraj_audio_count ?? 0),
        study_70min_status: !!data.study_70min_status,
        studied_book_name: data.studied_book_name || '',
      })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'دریافت اطلاعات گزارش با خطا مواجه شد.')
    } finally {
      setLoading(false)
    }
  }, [id, isEdit])

  useEffect(() => {
    loadReport()
  }, [loadReport])

  const isPresent = form.attendance_status === 'present'

  const handleAttendanceChange = (value) => {
    setForm((f) => ({
      ...f,
      attendance_status: value,
      memorized_pages: value === 'present' ? f.memorized_pages : '0',
      last_memorized_page: value === 'present' ? f.last_memorized_page : '',
    }))
  }

  const handleChange = (field) => (e) => {
    setForm((f) => ({ ...f, [field]: e.target.value }))
  }

  const handleStudyToggle = (e) => {
    const checked = e.target.checked
    setForm((f) => ({
      ...f,
      study_70min_status: checked,
      studied_book_name: checked ? f.studied_book_name : '',
    }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setSaving(true)
    setError('')
    setFieldErrors({})

    const payload = {
      teacher_id: form.teacher_id ? Number(form.teacher_id) : null,
      branch_id: form.branch_id ? Number(form.branch_id) : null,
      report_date: form.report_date,
      attendance_status: form.attendance_status,
      memorized_pages: isPresent ? (form.memorized_pages === '' ? 0 : Number(form.memorized_pages)) : 0,
      last_memorized_page: isPresent ? form.last_memorized_page || null : null,
      score: form.score !== '' ? Number(form.score) : null,
      description: form.description || null,
      tafsir_audio_count: form.tafsir_audio_count !== '' ? Number(form.tafsir_audio_count) : 0,
      nahj_audio_count: form.nahj_audio_count !== '' ? Number(form.nahj_audio_count) : 0,
      meraj_audio_count: form.meraj_audio_count !== '' ? Number(form.meraj_audio_count) : 0,
      study_70min_status: form.study_70min_status ? 1 : 0,
      studied_book_name: form.study_70min_status ? form.studied_book_name || null : null,
    }

    try {
      if (isEdit) {
        await api.put(`/teacher-reports/${id}`, payload)
      } else {
        await api.post('/teacher-reports', payload)
      }
      navigate('/reports/teacher')
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message)
        setFieldErrors(err.errors || {})
      } else {
        setError('ثبت گزارش با خطا مواجه شد.')
      }
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingSpinner />

  return (
    <div className="card">
      <div className="card-header">
        <h2>{isEdit ? 'ویرایش گزارش هفتگی مربی' : 'افزودن گزارش هفتگی مربی'}</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <form onSubmit={handleSubmit}>
        <div className="form-grid">
          <FormField label="مربی" htmlFor="teacher_id" required error={fieldErrors.teacher_id?.[0]}>
            {isManager ? (
              <Select
                id="teacher_id"
                value={form.teacher_id}
                onChange={handleChange('teacher_id')}
                invalid={!!fieldErrors.teacher_id}
                required
              >
                <option value="">انتخاب کنید...</option>
                {teachers.map((t) => (
                  <option key={t.id} value={t.id}>
                    {`${t.first_name || ''} ${t.last_name || ''}`.trim() || `#${t.id}`}
                  </option>
                ))}
              </Select>
            ) : (
              <TextInput id="teacher_id" value={form.teacher_id} disabled />
            )}
          </FormField>

          <FormField label="شعبه" htmlFor="branch_id" required error={fieldErrors.branch_id?.[0]}>
            {isOrgManager ? (
              <Select
                id="branch_id"
                value={form.branch_id}
                onChange={handleChange('branch_id')}
                invalid={!!fieldErrors.branch_id}
                required
              >
                <option value="">انتخاب کنید...</option>
                {branches.map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.name}
                  </option>
                ))}
              </Select>
            ) : (
              <TextInput id="branch_id" value={form.branch_id} disabled />
            )}
          </FormField>

          <FormField label="تاریخ گزارش" htmlFor="report_date" required error={fieldErrors.report_date?.[0]}>
            <JalaliDatePicker
              id="report_date"
              value={form.report_date}
              onChange={(v) => setForm((f) => ({ ...f, report_date: v }))}
              invalid={!!fieldErrors.report_date}
            />
          </FormField>

          <FormField label="امتیاز" htmlFor="score" error={fieldErrors.score?.[0]} hint="بین ۰ تا ۱۰۰ - اختیاری">
            <TextInput
              id="score"
              type="number"
              min="0"
              max="100"
              value={form.score}
              onChange={handleChange('score')}
              invalid={!!fieldErrors.score}
            />
          </FormField>
        </div>

        <div className="form-section">
          <div className="form-section-title">وضعیت حضور</div>
          <div className="radio-group">
            {ATTENDANCE_OPTIONS.map((opt) => (
              <label key={opt.value} className="radio-option">
                <input
                  type="radio"
                  name="attendance_status"
                  value={opt.value}
                  checked={form.attendance_status === opt.value}
                  onChange={() => handleAttendanceChange(opt.value)}
                />
                {opt.label}
              </label>
            ))}
          </div>
          {fieldErrors.attendance_status?.[0] ? (
            <span className="field-error">{fieldErrors.attendance_status[0]}</span>
          ) : null}
        </div>

        <div className="form-grid">
          <FormField
            label="صفحات حفظ‌شده"
            htmlFor="memorized_pages"
            error={fieldErrors.memorized_pages?.[0]}
            hint={!isPresent ? 'در صورت غیبت به‌صورت خودکار صفر است.' : undefined}
          >
            <TextInput
              id="memorized_pages"
              type="number"
              min="0"
              step="0.5"
              value={isPresent ? form.memorized_pages : '0'}
              onChange={handleChange('memorized_pages')}
              disabled={!isPresent}
              invalid={!!fieldErrors.memorized_pages}
            />
          </FormField>

          <FormField
            label="آخرین صفحه حفظ‌شده"
            htmlFor="last_memorized_page"
            error={fieldErrors.last_memorized_page?.[0]}
            hint={!isPresent ? 'در صورت غیبت غیرفعال است.' : undefined}
          >
            <TextInput
              id="last_memorized_page"
              value={isPresent ? form.last_memorized_page : ''}
              onChange={handleChange('last_memorized_page')}
              disabled={!isPresent}
              invalid={!!fieldErrors.last_memorized_page}
            />
          </FormField>
        </div>

        <div className="form-section">
          <div className="form-section-title">صوت‌های شنیده‌شده</div>
          <div className="form-grid">
            <FormField label="تعداد صوت تفسیر" htmlFor="tafsir_audio_count" error={fieldErrors.tafsir_audio_count?.[0]}>
              <TextInput
                id="tafsir_audio_count"
                type="number"
                min="0"
                value={form.tafsir_audio_count}
                onChange={handleChange('tafsir_audio_count')}
                invalid={!!fieldErrors.tafsir_audio_count}
              />
            </FormField>
            <FormField label="تعداد صوت نهج‌البلاغه" htmlFor="nahj_audio_count" error={fieldErrors.nahj_audio_count?.[0]}>
              <TextInput
                id="nahj_audio_count"
                type="number"
                min="0"
                value={form.nahj_audio_count}
                onChange={handleChange('nahj_audio_count')}
                invalid={!!fieldErrors.nahj_audio_count}
              />
            </FormField>
            <FormField label="تعداد صوت معراج السعاده" htmlFor="meraj_audio_count" error={fieldErrors.meraj_audio_count?.[0]}>
              <TextInput
                id="meraj_audio_count"
                type="number"
                min="0"
                value={form.meraj_audio_count}
                onChange={handleChange('meraj_audio_count')}
                invalid={!!fieldErrors.meraj_audio_count}
              />
            </FormField>
          </div>
        </div>

        <div className="form-section">
          <div className="form-section-title">مطالعه</div>
          <label className="checkbox-option" style={{ marginBottom: 12 }}>
            <input type="checkbox" checked={form.study_70min_status} onChange={handleStudyToggle} />
            ۷۰ دقیقه مطالعه
          </label>
          <FormField
            label="نام کتاب مطالعه‌شده"
            htmlFor="studied_book_name"
            required={form.study_70min_status}
            error={fieldErrors.studied_book_name?.[0]}
            hint={!form.study_70min_status ? 'فقط زمانی که ۷۰ دقیقه مطالعه تکمیل شده باشد، الزامی است.' : undefined}
          >
            <TextInput
              id="studied_book_name"
              value={form.studied_book_name}
              onChange={handleChange('studied_book_name')}
              disabled={!form.study_70min_status}
              required={form.study_70min_status}
              invalid={!!fieldErrors.studied_book_name}
            />
          </FormField>
        </div>

        <FormField label="توضیحات" htmlFor="description" error={fieldErrors.description?.[0]}>
          <Textarea id="description" value={form.description} onChange={handleChange('description')} />
        </FormField>

        <div className="form-actions">
          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving ? 'در حال ذخیره...' : 'ذخیره'}
          </button>
          <Link to="/reports/teacher" className="btn btn-outline">
            انصراف
          </Link>
        </div>
      </form>
    </div>
  )
}
