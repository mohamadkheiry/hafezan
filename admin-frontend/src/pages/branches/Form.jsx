import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import api, { ApiError } from '../../api/client'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import LoadingSpinner from '../../components/LoadingSpinner'
import SearchableSelect from '../../components/SearchableSelect'

const EMPTY_FORM = {
  name: '',
  code: '',
  address: '',
  phone: '',
  manager_name: '',
  status: 'active',
}

export default function BranchForm() {
  const { id } = useParams()
  const isEdit = !!id
  const navigate = useNavigate()

  const [form, setForm] = useState(EMPTY_FORM)
  const [loading, setLoading] = useState(isEdit)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  useEffect(() => {
    if (!isEdit) return
    let mounted = true
    setLoading(true)
    api
      .get(`/branches/${id}`)
      .then((res) => {
        if (!mounted) return
        const b = res.data || {}
        setForm({
          name: b.name || '',
          code: b.code || '',
          address: b.address || '',
          phone: b.phone || '',
          manager_name: b.manager_name || '',
          status: b.status || 'active',
        })
      })
      .catch((err) => {
        if (!mounted) return
        setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      })
      .finally(() => {
        if (mounted) setLoading(false)
      })
    return () => {
      mounted = false
    }
  }, [id, isEdit])

  const setField = (key, value) => {
    setForm((f) => ({ ...f, [key]: value }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    setFieldErrors({})
    setSubmitting(true)
    try {
      const payload = {
        name: form.name,
        code: form.code,
        address: form.address || null,
        phone: form.phone || null,
        manager_name: form.manager_name || null,
      }
      if (isEdit) {
        payload.status = form.status
        await api.put(`/branches/${id}`, payload)
      } else {
        await api.post('/branches', payload)
      }
      navigate('/branches')
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message || 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
        setFieldErrors(err.errors || {})
      } else {
        setError('خطایی رخ داد. لطفا دوباره تلاش کنید.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return <LoadingSpinner />

  return (
    <div>
      <div className="card-header">
        <h2>{isEdit ? 'ویرایش شعبه' : 'افزودن شعبه'}</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <form onSubmit={handleSubmit}>
          <div className="form-grid">
            <FormField label="نام شعبه" htmlFor="name" required error={fieldErrors.name?.[0]}>
              <TextInput
                id="name"
                invalid={!!fieldErrors.name}
                value={form.name}
                onChange={(e) => setField('name', e.target.value)}
                required
              />
            </FormField>

            <FormField label="کد شعبه" htmlFor="code" required error={fieldErrors.code?.[0]}>
              <TextInput
                id="code"
                invalid={!!fieldErrors.code}
                value={form.code}
                onChange={(e) => setField('code', e.target.value)}
                required
              />
            </FormField>

            <FormField label="تلفن" htmlFor="phone" error={fieldErrors.phone?.[0]}>
              <TextInput
                id="phone"
                invalid={!!fieldErrors.phone}
                value={form.phone}
                onChange={(e) => setField('phone', e.target.value)}
              />
            </FormField>

            <FormField label="مسئول شعبه" htmlFor="manager_name" error={fieldErrors.manager_name?.[0]}>
              <TextInput
                id="manager_name"
                invalid={!!fieldErrors.manager_name}
                value={form.manager_name}
                onChange={(e) => setField('manager_name', e.target.value)}
              />
            </FormField>

            {isEdit ? (
              <FormField label="وضعیت" htmlFor="status" error={fieldErrors.status?.[0]}>
                <SearchableSelect
                  id="status"
                  invalid={!!fieldErrors.status}
                  value={form.status}
                  onChange={(v) => setField('status', v)}
                  options={[
                    { value: 'active', label: 'فعال' },
                    { value: 'inactive', label: 'غیرفعال' },
                  ]}
                />
              </FormField>
            ) : null}

            <FormField label="آدرس" htmlFor="address" error={fieldErrors.address?.[0]}>
              <Textarea
                id="address"
                invalid={!!fieldErrors.address}
                rows={3}
                value={form.address}
                onChange={(e) => setField('address', e.target.value)}
              />
            </FormField>
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting}>
              {submitting ? 'در حال ذخیره...' : 'ذخیره'}
            </button>
            <button type="button" className="btn btn-outline" onClick={() => navigate('/branches')} disabled={submitting}>
              انصراف
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
