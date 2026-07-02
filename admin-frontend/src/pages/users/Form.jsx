import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import FileUploadField from '../../components/FileUploadField'
import JalaliDatePicker from '../../components/JalaliDatePicker'
import LoadingSpinner from '../../components/LoadingSpinner'
import SearchableSelect from '../../components/SearchableSelect'

const EMPTY_FORM = {
  username: '',
  password: '',
  password_confirmation: '',
  first_name: '',
  last_name: '',
  mobile: '',
  nationality: 'iranian',
  national_id: '',
  fida_code: '',
  branch_id: '',
  gender: '',
  father_name: '',
  birth_date: '',
  marital_status: '',
  education: '',
  residence_place: '',
  address: '',
  instagram: '',
  telegram: '',
  memorization_background: '',
  role_slugs: ['quran_learner'],
  status: 'approved',
}

export default function UserForm() {
  const { id } = useParams()
  const isEdit = !!id
  const navigate = useNavigate()
  const { user, hasRole, hasPermission } = useAuth()
  const isOrgManager = hasRole('organization_manager')
  const canManageUsers = hasPermission('manage_users')
  const canManageRoles = hasPermission('manage_roles')

  const [form, setForm] = useState(EMPTY_FORM)
  const [tajweedAudio, setTajweedAudio] = useState(null)
  const [existingAudioUrl, setExistingAudioUrl] = useState('')
  const [roles, setRoles] = useState([])
  const [branches, setBranches] = useState([])

  const [loading, setLoading] = useState(isEdit)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  // اطلاعات مربوط به بخش‌های مخصوص حالت ویرایش (نقش‌ها/شعبه/بازنشانی رمز عبور)
  const [currentRoles, setCurrentRoles] = useState([])
  const [selectedRoleIds, setSelectedRoleIds] = useState([])
  const [rolesSaving, setRolesSaving] = useState(false)
  const [rolesMessage, setRolesMessage] = useState('')

  const [branchChangeId, setBranchChangeId] = useState('')
  const [branchSaving, setBranchSaving] = useState(false)
  const [branchMessage, setBranchMessage] = useState('')

  const [newPassword, setNewPassword] = useState('')
  const [resettingPassword, setResettingPassword] = useState(false)
  const [resetMessage, setResetMessage] = useState('')

  useEffect(() => {
    api
      .get('/roles')
      .then((res) => setRoles(res.data || []))
      .catch(() => {})
  }, [])

  useEffect(() => {
    if (!isOrgManager) return
    api
      .get('/branches', { all: 1 })
      .then((res) => setBranches(res.data || []))
      .catch(() => {})
  }, [isOrgManager])

  useEffect(() => {
    if (!isEdit) return
    let mounted = true
    setLoading(true)
    api
      .get(`/users/${id}`)
      .then((res) => {
        if (!mounted) return
        const u = res.data || {}
        const social = u.social_links || {}
        setForm((f) => ({
          ...f,
          username: u.username || '',
          first_name: u.first_name || '',
          last_name: u.last_name || '',
          mobile: u.mobile || '',
          nationality: u.nationality || 'iranian',
          national_id: u.national_id || '',
          fida_code: u.fida_code || '',
          branch_id: u.branch_id || '',
          gender: u.gender || '',
          father_name: u.father_name || '',
          birth_date: u.birth_date || '',
          marital_status: u.marital_status || '',
          education: u.education || '',
          residence_place: u.residence_place || '',
          address: u.address || '',
          instagram: social.instagram || '',
          telegram: social.telegram || '',
          memorization_background: u.memorization_background || '',
        }))
        setCurrentRoles(u.roles || [])
        setSelectedRoleIds((u.roles || []).map((r) => r.id))
        setBranchChangeId(u.branch_id || '')
        setExistingAudioUrl(u.tajweed_audio_url || '')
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

  const toggleRoleSlug = (slug) => {
    setForm((f) => {
      const has = f.role_slugs.includes(slug)
      return { ...f, role_slugs: has ? f.role_slugs.filter((s) => s !== slug) : [...f.role_slugs, slug] }
    })
  }

  const branchLocked = !isOrgManager
  const lockedBranchLabel = useMemo(() => {
    if (!branchLocked) return ''
    const found = branches.find((b) => b.id === user?.branch_id)
    return found ? found.name : user?.branch_id ? `شعبه #${user.branch_id}` : '-'
  }, [branchLocked, branches, user])

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    setFieldErrors({})
    setSubmitting(true)
    try {
      if (isEdit) {
        const payload = {
          first_name: form.first_name,
          last_name: form.last_name,
          mobile: form.mobile,
          address: form.address || null,
          gender: form.gender || null,
          father_name: form.father_name || null,
          marital_status: form.marital_status || null,
          education: form.education || null,
          residence_place: form.residence_place || null,
          memorization_background: form.memorization_background || null,
          national_id: form.national_id || null,
          fida_code: form.fida_code || null,
          social_links: { instagram: form.instagram || '', telegram: form.telegram || '' },
          birth_date: form.birth_date || null,
        }
        if (canManageUsers) {
          payload.username = form.username
        }
        await api.put(`/users/${id}`, payload)
      } else {
        const fd = new FormData()
        fd.append('username', form.username)
        fd.append('password', form.password)
        fd.append('password_confirmation', form.password_confirmation)
        fd.append('first_name', form.first_name)
        fd.append('last_name', form.last_name)
        fd.append('mobile', form.mobile)
        fd.append('nationality', form.nationality)
        if (form.nationality === 'iranian') {
          fd.append('national_id', form.national_id)
        } else {
          fd.append('fida_code', form.fida_code)
        }
        fd.append('branch_id', branchLocked ? user?.branch_id || '' : form.branch_id)
        if (form.gender) fd.append('gender', form.gender)
        if (form.father_name) fd.append('father_name', form.father_name)
        if (form.birth_date) fd.append('birth_date', form.birth_date)
        if (form.marital_status) fd.append('marital_status', form.marital_status)
        if (form.education) fd.append('education', form.education)
        if (form.residence_place) fd.append('residence_place', form.residence_place)
        if (form.address) fd.append('address', form.address)
        if (form.instagram || form.telegram) {
          fd.append('social_links', JSON.stringify({ instagram: form.instagram || '', telegram: form.telegram || '' }))
        }
        if (form.memorization_background) fd.append('memorization_background', form.memorization_background)
        fd.append('status', form.status)
        const slugs = form.role_slugs.length ? form.role_slugs : ['quran_learner']
        slugs.forEach((slug) => fd.append('role_slugs[]', slug))
        if (tajweedAudio) fd.append('tajweed_audio', tajweedAudio)

        await api.post('/users', fd)
      }
      navigate('/users')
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

  const toggleRoleId = (roleId) => {
    setSelectedRoleIds((ids) => (ids.includes(roleId) ? ids.filter((i) => i !== roleId) : [...ids, roleId]))
  }

  const handleSaveRoles = async () => {
    setRolesSaving(true)
    setRolesMessage('')
    try {
      const res = await api.post(`/users/${id}/roles`, { role_ids: selectedRoleIds })
      setCurrentRoles(res.data?.roles || [])
      setRolesMessage('نقش‌ها با موفقیت به‌روزرسانی شد.')
    } catch (err) {
      setRolesMessage(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setRolesSaving(false)
    }
  }

  const handleChangeBranch = async () => {
    setBranchSaving(true)
    setBranchMessage('')
    try {
      await api.post(`/users/${id}/branch`, { branch_id: Number(branchChangeId) })
      setBranchMessage('شعبه کاربر با موفقیت تغییر یافت.')
    } catch (err) {
      setBranchMessage(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setBranchSaving(false)
    }
  }

  const handleResetPassword = async () => {
    setResettingPassword(true)
    setResetMessage('')
    try {
      await api.post(`/users/${id}/reset-password`, { new_password: newPassword })
      setResetMessage('رمز عبور با موفقیت بازنشانی شد.')
      setNewPassword('')
    } catch (err) {
      setResetMessage(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setResettingPassword(false)
    }
  }

  if (loading) return <LoadingSpinner />

  return (
    <div>
      <div className="card-header">
        <h2>{isEdit ? 'ویرایش کاربر' : 'افزودن کاربر'}</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <form onSubmit={handleSubmit}>
          <div className="form-section">
            <div className="form-section-title">اطلاعات حساب کاربری</div>
            <div className="form-grid">
              <FormField label="نام کاربری" htmlFor="username" required error={fieldErrors.username?.[0]}>
                <TextInput
                  id="username"
                  invalid={!!fieldErrors.username}
                  value={form.username}
                  onChange={(e) => setField('username', e.target.value)}
                  disabled={isEdit && !canManageUsers}
                  required
                />
              </FormField>

              {!isEdit ? (
                <>
                  <FormField label="رمز عبور" htmlFor="password" required error={fieldErrors.password?.[0]}>
                    <TextInput
                      id="password"
                      type="password"
                      invalid={!!fieldErrors.password}
                      value={form.password}
                      onChange={(e) => setField('password', e.target.value)}
                      required
                    />
                  </FormField>
                  <FormField
                    label="تکرار رمز عبور"
                    htmlFor="password_confirmation"
                    required
                    error={fieldErrors.password_confirmation?.[0]}
                  >
                    <TextInput
                      id="password_confirmation"
                      type="password"
                      invalid={!!fieldErrors.password_confirmation}
                      value={form.password_confirmation}
                      onChange={(e) => setField('password_confirmation', e.target.value)}
                      required
                    />
                  </FormField>
                </>
              ) : null}

              <FormField label="موبایل" htmlFor="mobile" required error={fieldErrors.mobile?.[0]}>
                <TextInput
                  id="mobile"
                  invalid={!!fieldErrors.mobile}
                  value={form.mobile}
                  onChange={(e) => setField('mobile', e.target.value)}
                  required
                />
              </FormField>
            </div>
          </div>

          <div className="form-section">
            <div className="form-section-title">اطلاعات شخصی</div>
            <div className="form-grid">
              <FormField label="نام" htmlFor="first_name" required error={fieldErrors.first_name?.[0]}>
                <TextInput
                  id="first_name"
                  invalid={!!fieldErrors.first_name}
                  value={form.first_name}
                  onChange={(e) => setField('first_name', e.target.value)}
                  required
                />
              </FormField>
              <FormField label="نام خانوادگی" htmlFor="last_name" required error={fieldErrors.last_name?.[0]}>
                <TextInput
                  id="last_name"
                  invalid={!!fieldErrors.last_name}
                  value={form.last_name}
                  onChange={(e) => setField('last_name', e.target.value)}
                  required
                />
              </FormField>
              <FormField label="نام پدر" htmlFor="father_name" error={fieldErrors.father_name?.[0]}>
                <TextInput
                  id="father_name"
                  invalid={!!fieldErrors.father_name}
                  value={form.father_name}
                  onChange={(e) => setField('father_name', e.target.value)}
                />
              </FormField>

              <FormField label="ملیت" htmlFor="nationality" required error={fieldErrors.nationality?.[0]}>
                <SearchableSelect
                  id="nationality"
                  invalid={!!fieldErrors.nationality}
                  value={form.nationality}
                  onChange={(v) => setField('nationality', v)}
                  disabled={isEdit}
                  options={[
                    { value: 'iranian', label: 'ایرانی' },
                    { value: 'non_iranian', label: 'غیرایرانی' },
                  ]}
                />
              </FormField>

              {form.nationality === 'iranian' ? (
                <FormField label="کد ملی" htmlFor="national_id" required error={fieldErrors.national_id?.[0]}>
                  <TextInput
                    id="national_id"
                    invalid={!!fieldErrors.national_id}
                    value={form.national_id}
                    onChange={(e) => setField('national_id', e.target.value)}
                  />
                </FormField>
              ) : (
                <FormField label="کد فیدا" htmlFor="fida_code" required error={fieldErrors.fida_code?.[0]}>
                  <TextInput
                    id="fida_code"
                    invalid={!!fieldErrors.fida_code}
                    value={form.fida_code}
                    onChange={(e) => setField('fida_code', e.target.value)}
                  />
                </FormField>
              )}

              <FormField label="جنسیت" htmlFor="gender" error={fieldErrors.gender?.[0]}>
                <SearchableSelect
                  id="gender"
                  invalid={!!fieldErrors.gender}
                  value={form.gender}
                  onChange={(v) => setField('gender', v)}
                  emptyLabel="انتخاب کنید"
                  options={[
                    { value: 'male', label: 'مرد' },
                    { value: 'female', label: 'زن' },
                  ]}
                />
              </FormField>

              <FormField label="تاریخ تولد" htmlFor="birth_date" error={fieldErrors.birth_date?.[0]}>
                <JalaliDatePicker
                  id="birth_date"
                  value={form.birth_date}
                  onChange={(v) => setField('birth_date', v)}
                  invalid={!!fieldErrors.birth_date}
                />
              </FormField>

              <FormField label="وضعیت تاهل" htmlFor="marital_status" error={fieldErrors.marital_status?.[0]}>
                <SearchableSelect
                  id="marital_status"
                  invalid={!!fieldErrors.marital_status}
                  value={form.marital_status}
                  onChange={(v) => setField('marital_status', v)}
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
                <TextInput
                  id="education"
                  invalid={!!fieldErrors.education}
                  value={form.education}
                  onChange={(e) => setField('education', e.target.value)}
                />
              </FormField>
              <FormField label="محل سکونت" htmlFor="residence_place" error={fieldErrors.residence_place?.[0]}>
                <TextInput
                  id="residence_place"
                  invalid={!!fieldErrors.residence_place}
                  value={form.residence_place}
                  onChange={(e) => setField('residence_place', e.target.value)}
                />
              </FormField>
              <FormField label="آدرس" htmlFor="address" error={fieldErrors.address?.[0]}>
                <Textarea
                  id="address"
                  invalid={!!fieldErrors.address}
                  rows={3}
                  value={form.address}
                  onChange={(e) => setField('address', e.target.value)}
                />
              </FormField>
              <FormField
                label="پیشینه حفظ قرآن"
                htmlFor="memorization_background"
                error={fieldErrors.memorization_background?.[0]}
              >
                <Textarea
                  id="memorization_background"
                  invalid={!!fieldErrors.memorization_background}
                  rows={3}
                  value={form.memorization_background}
                  onChange={(e) => setField('memorization_background', e.target.value)}
                />
              </FormField>
            </div>
          </div>

          <div className="form-section">
            <div className="form-section-title">شبکه‌های اجتماعی</div>
            <div className="form-grid">
              <FormField label="اینستاگرام" htmlFor="instagram" error={fieldErrors.instagram?.[0]}>
                <TextInput
                  id="instagram"
                  invalid={!!fieldErrors.instagram}
                  value={form.instagram}
                  onChange={(e) => setField('instagram', e.target.value)}
                />
              </FormField>
              <FormField label="تلگرام" htmlFor="telegram" error={fieldErrors.telegram?.[0]}>
                <TextInput
                  id="telegram"
                  invalid={!!fieldErrors.telegram}
                  value={form.telegram}
                  onChange={(e) => setField('telegram', e.target.value)}
                />
              </FormField>
            </div>
          </div>

          {!isEdit ? (
            <div className="form-section">
              <div className="form-section-title">شعبه و نقش‌ها</div>
              <div className="form-grid">
                <FormField label="شعبه" htmlFor="branch_id" required error={fieldErrors.branch_id?.[0]}>
                  {branchLocked ? (
                    <TextInput id="branch_id" value={lockedBranchLabel} disabled readOnly />
                  ) : (
                    <SearchableSelect
                      id="branch_id"
                      invalid={!!fieldErrors.branch_id}
                      value={form.branch_id}
                      onChange={(v) => setField('branch_id', v)}
                      placeholder="انتخاب کنید"
                      options={branches.map((b) => ({ value: b.id, label: b.name }))}
                    />
                  )}
                </FormField>
              </div>

              <FormField label="نقش‌ها" error={fieldErrors.role_slugs?.[0]}>
                <div className="checkbox-option" style={{ flexWrap: 'wrap', display: 'flex', gap: 12 }}>
                  {roles.map((r) => (
                    <label key={r.id} className="checkbox-option">
                      <input
                        type="checkbox"
                        checked={form.role_slugs.includes(r.slug)}
                        onChange={() => toggleRoleSlug(r.slug)}
                      />
                      {r.name_fa}
                    </label>
                  ))}
                </div>
              </FormField>
            </div>
          ) : null}

          <div className="form-section">
            <div className="form-section-title">فایل صوتی تجوید</div>
            {isEdit ? (
              existingAudioUrl ? (
                <div className="form-field">
                  <label>نمونه صوت ارسال‌شده توسط کاربر</label>
                  <audio controls preload="none" style={{ width: '100%', maxWidth: 360 }} src={existingAudioUrl} />
                </div>
              ) : (
                <p className="text-muted" style={{ marginTop: 0 }}>کاربر فایل صوتی تجوید ارسال نکرده است.</p>
              )
            ) : (
              <FileUploadField
                id="tajweed_audio"
                label="فایل صوتی تجوید (اختیاری)"
                accept="audio/*"
                error={fieldErrors.tajweed_audio?.[0]}
                onChange={setTajweedAudio}
                existingUrl={existingAudioUrl}
              />
            )}
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting}>
              {submitting ? 'در حال ذخیره...' : 'ذخیره'}
            </button>
            <button type="button" className="btn btn-outline" onClick={() => navigate('/users')} disabled={submitting}>
              انصراف
            </button>
          </div>
        </form>
      </div>

      {isEdit && canManageRoles ? (
        <div className="card">
          <div className="form-section-title">مدیریت نقش‌های کاربر</div>
          {rolesMessage ? <div className="alert alert-success">{rolesMessage}</div> : null}
          <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
            {roles.map((r) => (
              <label key={r.id} className="checkbox-option">
                <input type="checkbox" checked={selectedRoleIds.includes(r.id)} onChange={() => toggleRoleId(r.id)} />
                {r.name_fa}
              </label>
            ))}
          </div>
          <button type="button" className="btn btn-primary btn-sm" onClick={handleSaveRoles} disabled={rolesSaving}>
            {rolesSaving ? 'در حال ذخیره...' : 'ذخیره نقش‌ها'}
          </button>
          {currentRoles.length ? (
            <div style={{ marginTop: 10, fontSize: 12.5, color: 'var(--color-text-muted)' }}>
              نقش‌های فعلی: {currentRoles.map((r) => r.name_fa || r.slug).join('، ')}
            </div>
          ) : null}
        </div>
      ) : null}

      {isEdit && isOrgManager ? (
        <div className="card">
          <div className="form-section-title">تغییر شعبه کاربر</div>
          {branchMessage ? <div className="alert alert-success">{branchMessage}</div> : null}
          <div style={{ display: 'flex', gap: 12, alignItems: 'flex-end', flexWrap: 'wrap' }}>
            <div className="form-field" style={{ minWidth: 220, marginBottom: 0 }}>
              <label htmlFor="branch_change">شعبه جدید</label>
              <SearchableSelect
                id="branch_change"
                value={branchChangeId}
                onChange={setBranchChangeId}
                placeholder="انتخاب کنید"
                options={branches.map((b) => ({ value: b.id, label: b.name }))}
              />
            </div>
            <button
              type="button"
              className="btn btn-primary btn-sm"
              onClick={handleChangeBranch}
              disabled={branchSaving || !branchChangeId}
            >
              {branchSaving ? 'در حال ذخیره...' : 'تغییر شعبه'}
            </button>
          </div>
        </div>
      ) : null}

      {isEdit && canManageUsers ? (
        <div className="card">
          <div className="form-section-title">بازنشانی رمز عبور</div>
          {resetMessage ? <div className="alert alert-success">{resetMessage}</div> : null}
          <div style={{ display: 'flex', gap: 12, alignItems: 'flex-end', flexWrap: 'wrap' }}>
            <div className="form-field" style={{ minWidth: 220, marginBottom: 0 }}>
              <label htmlFor="new_password">رمز عبور جدید</label>
              <input
                id="new_password"
                type="password"
                className="form-control"
                value={newPassword}
                onChange={(e) => setNewPassword(e.target.value)}
              />
            </div>
            <button
              type="button"
              className="btn btn-primary btn-sm"
              onClick={handleResetPassword}
              disabled={resettingPassword || newPassword.length < 8}
            >
              {resettingPassword ? 'در حال بازنشانی...' : 'بازنشانی رمز عبور'}
            </button>
          </div>
        </div>
      ) : null}
    </div>
  )
}
