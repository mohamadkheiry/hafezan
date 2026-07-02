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
  learner_id: '',
  teacher_id: '',
  branch_id: '',
  report_date: '',
  attendance_status: 'present',
  memorized_pages: '',
  last_memorized_page: '',
  score: '',
  description: '',
}

export default function LearnerReportForm() {
  const { id } = useParams()
  const isEdit = !!id
  const navigate = useNavigate()
  const { user, hasRole } = useAuth()

  const [form, setForm] = useState(emptyForm)
  const [learners, setLearners] = useState([])
  const [teachers, setTeachers] = useState([])
  const [branches, setBranches] = useState([])
  const [loading, setLoading] = useState(isEdit)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const isOrgManager = hasRole('organization_manager')

  useEffect(() => {
    let mounted = true
    async function loadOptions() {
      try {
        const { data } = await api.get('/users', { role: 'quran_learner', per_page: 200 })
        if (mounted) setLearners(data)
      } catch {
        // ignore - restricted roles may not have access to the full user list
      }
      try {
        const { data } = await api.get('/users', { role: 'teacher', per_page: 200 })
        if (mounted) setTeachers(data)
      } catch {
        // ignore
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
  }, [isOrgManager, user, isEdit])

  const loadReport = useCallback(async () => {
    if (!isEdit) return
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get(`/learner-reports/${id}`)
      setForm({
        learner_id: String(data.learner_id ?? ''),
        teacher_id: data.teacher_id ? String(data.teacher_id) : '',
        branch_id: String(data.branch_id ?? ''),
        report_date: data.report_date || '',
        attendance_status: data.attendance_status || 'present',
        memorized_pages: data.attendance_status === 'present' ? String(data.memorized_pages ?? '') : '',
        last_memorized_page: data.attendance_status === 'present' ? data.last_memorized_page || '' : '',
        score: data.score !== null && data.score !== undefined ? String(data.score) : '',
        description: data.description || '',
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

  const handleSubmit = async (e) => {
    e.preventDefault()
    setSaving(true)
    setError('')
    setFieldErrors({})

    const payload = {
      learner_id: form.learner_id ? Number(form.learner_id) : null,
      teacher_id: form.teacher_id ? Number(form.teacher_id) : null,
      branch_id: form.branch_id ? Number(form.branch_id) : null,
      report_date: form.report_date,
      attendance_status: form.attendance_status,
      memorized_pages: isPresent ? (form.memorized_pages === '' ? 0 : Number(form.memorized_pages)) : 0,
      last_memorized_page: isPresent ? form.last_memorized_page || null : null,
      score: form.score !== '' ? Number(form.score) : null,
      description: form.description || null,
    }

    try {
      if (isEdit) {
        await api.put(`/learner-reports/${id}`, payload)
      } else {
        await api.post('/learner-reports', payload)
      }
      navigate('/reports/learner')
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
        <h2>{isEdit ? 'ویرایش گزارش هفتگی قرآن‌آموز' : 'افزودن گزارش هفتگی قرآن‌آموز'}</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <form onSubmit={handleSubmit}>
        <div className="form-grid">
          <FormField label="قرآن‌آموز" htmlFor="learner_id" required error={fieldErrors.learner_id?.[0]}>
            <Select
              id="learner_id"
              value={form.learner_id}
              onChange={handleChange('learner_id')}
              invalid={!!fieldErrors.learner_id}
              required
            >
              <option value="">انتخاب کنید...</option>
              {learners.map((l) => (
                <option key={l.id} value={l.id}>
                  {`${l.first_name || ''} ${l.last_name || ''}`.trim() || `#${l.id}`}
                </option>
              ))}
            </Select>
          </FormField>

          <FormField label="مربی" htmlFor="teacher_id" error={fieldErrors.teacher_id?.[0]} hint="اختیاری">
            <Select
              id="teacher_id"
              value={form.teacher_id}
              onChange={handleChange('teacher_id')}
              invalid={!!fieldErrors.teacher_id}
            >
              <option value="">بدون مربی</option>
              {teachers.map((t) => (
                <option key={t.id} value={t.id}>
                  {`${t.first_name || ''} ${t.last_name || ''}`.trim() || `#${t.id}`}
                </option>
              ))}
            </Select>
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

        <FormField label="توضیحات" htmlFor="description" error={fieldErrors.description?.[0]}>
          <Textarea id="description" value={form.description} onChange={handleChange('description')} />
        </FormField>

        <div className="form-actions">
          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving ? 'در حال ذخیره...' : 'ذخیره'}
          </button>
          <Link to="/reports/learner" className="btn btn-outline">
            انصراف
          </Link>
        </div>
      </form>
    </div>
  )
}
