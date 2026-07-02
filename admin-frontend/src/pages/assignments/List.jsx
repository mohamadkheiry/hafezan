import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import { toJalaliString } from '../../utils/jalali'

export default function AssignmentList() {
  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const [activeOnly, setActiveOnly] = useState(false)
  const [page, setPage] = useState(1)

  const [learners, setLearners] = useState([])
  const [teachers, setTeachers] = useState([])
  const [learnerId, setLearnerId] = useState('')
  const [teacherId, setTeacherId] = useState('')
  const [creating, setCreating] = useState(false)
  const [createError, setCreateError] = useState('')

  const [unassignTarget, setUnassignTarget] = useState(null)
  const [unassigning, setUnassigning] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (activeOnly) params.active_only = 1
      const res = await api.get('/assignments', params)
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page, activeOnly])

  useEffect(() => {
    load()
  }, [load])

  useEffect(() => {
    let mounted = true
    ;(async () => {
      try {
        const [learnerRes, teacherRes] = await Promise.all([
          api.get('/users', { role: 'quran_learner', per_page: 200 }),
          api.get('/users', { role: 'teacher', per_page: 200 }),
        ])
        if (!mounted) return
        setLearners(learnerRes.data || [])
        setTeachers(teacherRes.data || [])
      } catch {
        // اگر لیست کاربران قابل بارگذاری نبود، فرم افزودن به سادگی خالی می‌ماند
      }
    })()
    return () => {
      mounted = false
    }
  }, [])

  const handleCreate = async (e) => {
    e.preventDefault()
    setCreateError('')
    if (!learnerId || !teacherId) {
      setCreateError('انتخاب قرآن‌آموز و مربی الزامی است.')
      return
    }
    setCreating(true)
    try {
      await api.post('/assignments', { learner_id: Number(learnerId), teacher_id: Number(teacherId) })
      setLearnerId('')
      setTeacherId('')
      setPage(1)
      load()
    } catch (err) {
      setCreateError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setCreating(false)
    }
  }

  const handleUnassign = async () => {
    if (!unassignTarget) return
    setUnassigning(true)
    try {
      await api.post(`/assignments/${unassignTarget.id}/unassign`)
      setUnassignTarget(null)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      setUnassignTarget(null)
    } finally {
      setUnassigning(false)
    }
  }

  const userLabel = (u) => `${u.first_name || ''} ${u.last_name || ''}`.trim() || u.username

  const columns = [
    { key: 'teacher_name', label: 'مربی', render: (row) => row.teacher_name || '-' },
    { key: 'learner_name', label: 'قرآن‌آموز', render: (row) => row.learner_name || '-' },
    { key: 'assigned_at', label: 'تاریخ تخصیص', render: (row) => toJalaliString(row.assigned_at) },
    {
      key: 'is_active',
      label: 'وضعیت',
      render: (row) => (
        <span className={`badge ${row.is_active ? 'badge-success' : 'badge-muted'}`}>
          {row.is_active ? 'فعال' : 'غیرفعال'}
        </span>
      ),
    },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) =>
        row.is_active ? (
          <button type="button" className="btn btn-danger btn-sm" onClick={() => setUnassignTarget(row)}>
            لغو تخصیص
          </button>
        ) : (
          '-'
        ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>تخصیص مربی به قرآن‌آموز</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <div className="form-section-title">افزودن تخصیص جدید</div>
        {createError ? <div className="alert alert-danger">{createError}</div> : null}
        <form onSubmit={handleCreate} style={{ display: 'flex', gap: 12, alignItems: 'flex-end', flexWrap: 'wrap' }}>
          <div className="form-field" style={{ minWidth: 220 }}>
            <label htmlFor="learner_id">قرآن‌آموز</label>
            <select
              id="learner_id"
              className="form-control"
              value={learnerId}
              onChange={(e) => setLearnerId(e.target.value)}
            >
              <option value="">انتخاب کنید...</option>
              {learners.map((u) => (
                <option key={u.id} value={u.id}>
                  {userLabel(u)}
                </option>
              ))}
            </select>
          </div>
          <div className="form-field" style={{ minWidth: 220 }}>
            <label htmlFor="teacher_id">مربی</label>
            <select
              id="teacher_id"
              className="form-control"
              value={teacherId}
              onChange={(e) => setTeacherId(e.target.value)}
            >
              <option value="">انتخاب کنید...</option>
              {teachers.map((u) => (
                <option key={u.id} value={u.id}>
                  {userLabel(u)}
                </option>
              ))}
            </select>
          </div>
          <div className="form-field" style={{ marginBottom: 0 }}>
            <button type="submit" className="btn btn-primary" disabled={creating}>
              {creating ? 'در حال ثبت...' : 'افزودن تخصیص'}
            </button>
          </div>
        </form>
      </div>

      <div className="card">
        <div className="table-toolbar">
          <label className="checkbox-option" style={{ margin: 0 }}>
            <input
              type="checkbox"
              checked={activeOnly}
              onChange={(e) => {
                setActiveOnly(e.target.checked)
                setPage(1)
              }}
            />
            فقط فعال‌ها
          </label>
        </div>

        <DataTable
          columns={columns}
          rows={rows}
          loading={loading}
          meta={meta}
          onPageChange={setPage}
          emptyTitle="تخصیصی یافت نشد."
        />
      </div>

      <ConfirmDialog
        open={!!unassignTarget}
        title="لغو تخصیص"
        message="آیا از لغو این تخصیص اطمینان دارید؟"
        confirmLabel="لغو تخصیص"
        danger
        loading={unassigning}
        onConfirm={handleUnassign}
        onCancel={() => setUnassignTarget(null)}
      />
    </div>
  )
}
