import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { ApiError, downloadBlob } from '../../../api/client'
import { useAuth } from '../../../context/AuthContext'
import DataTable from '../../../components/DataTable'
import StatusBadge from '../../../components/StatusBadge'
import ConfirmDialog from '../../../components/ConfirmDialog'
import { Select, TextInput } from '../../../components/FormField'
import JalaliDatePicker from '../../../components/JalaliDatePicker'

const ATTENDANCE_OPTIONS = [
  { value: '', label: 'همه وضعیت‌ها' },
  { value: 'present', label: 'حاضر' },
  { value: 'excused_absence', label: 'غیبت موجه' },
  { value: 'unexcused_absence', label: 'غیبت غیرموجه' },
]

const SORT_OPTIONS = [
  { value: 'newest', label: 'جدیدترین' },
  { value: 'oldest', label: 'قدیمی‌ترین' },
  { value: 'score', label: 'بیشترین امتیاز' },
]

export default function LearnerReportList() {
  const { hasPermission } = useAuth()
  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [sort, setSort] = useState('newest')

  const [search, setSearch] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [attendance, setAttendance] = useState('')
  const [scoreMin, setScoreMin] = useState('')
  const [scoreMax, setScoreMax] = useState('')

  const [learnerNames, setLearnerNames] = useState({})
  const [teacherNames, setTeacherNames] = useState({})

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)
  const [exporting, setExporting] = useState(false)

  // Best-effort name lookups; some restricted roles may not have permission to list users.
  useEffect(() => {
    let mounted = true
    async function loadNames() {
      try {
        const { data } = await api.get('/users', { role: 'quran_learner', per_page: 200 })
        if (!mounted) return
        const map = {}
        data.forEach((u) => {
          map[u.id] = `${u.first_name || ''} ${u.last_name || ''}`.trim()
        })
        setLearnerNames(map)
      } catch {
        // ignore - fallback to showing raw IDs
      }
      try {
        const { data } = await api.get('/users', { role: 'teacher', per_page: 200 })
        if (!mounted) return
        const map = {}
        data.forEach((u) => {
          map[u.id] = `${u.first_name || ''} ${u.last_name || ''}`.trim()
        })
        setTeacherNames(map)
      } catch {
        // ignore
      }
    }
    loadNames()
    return () => {
      mounted = false
    }
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = {
        page,
        per_page: 20,
        sort,
      }
      if (search) params.search = search
      if (dateFrom) params.date_from = dateFrom
      if (dateTo) params.date_to = dateTo
      if (attendance) params.attendance = attendance
      if (scoreMin !== '') params.score_min = scoreMin
      if (scoreMax !== '') params.score_max = scoreMax

      const { data, meta: m } = await api.get('/learner-reports', params)
      setRows(data)
      setMeta(m)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطا در دریافت گزارش‌ها.')
    } finally {
      setLoading(false)
    }
  }, [page, sort, search, dateFrom, dateTo, attendance, scoreMin, scoreMax])

  useEffect(() => {
    load()
  }, [load])

  const handleSearchSubmit = (e) => {
    e.preventDefault()
    setPage(1)
    load()
  }

  const handleDelete = async () => {
    if (!deleteTarget) return
    setDeleting(true)
    try {
      await api.delete(`/learner-reports/${deleteTarget.id}`)
      setDeleteTarget(null)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'حذف گزارش با خطا مواجه شد.')
      setDeleteTarget(null)
    } finally {
      setDeleting(false)
    }
  }

  const handleExport = async () => {
    setExporting(true)
    try {
      const params = {}
      if (search) params.search = search
      if (dateFrom) params.date_from = dateFrom
      if (dateTo) params.date_to = dateTo
      if (attendance) params.attendance = attendance
      if (scoreMin !== '') params.score_min = scoreMin
      if (scoreMax !== '') params.score_max = scoreMax
      const blob = await api.download('/learner-reports/export', params)
      downloadBlob(blob, 'learner-reports.xlsx')
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خروجی گرفتن با خطا مواجه شد.')
    } finally {
      setExporting(false)
    }
  }

  const handlePrintCard = (learnerId) => {
    window.open('/api/v1/learner-reports/' + learnerId + '/print-card', '_blank')
  }

  const columns = [
    {
      key: 'learner_id',
      label: 'قرآن‌آموز',
      render: (row) => learnerNames[row.learner_id] || `#${row.learner_id}`,
    },
    {
      key: 'teacher_id',
      label: 'مربی',
      render: (row) => (row.teacher_id ? teacherNames[row.teacher_id] || `#${row.teacher_id}` : '-'),
    },
    { key: 'report_date_jalali', label: 'تاریخ', sortable: true },
    {
      key: 'attendance_status',
      label: 'وضعیت حضور',
      render: (row) => <StatusBadge status={row.attendance_status} label={row.attendance_status_label} />,
    },
    { key: 'memorized_pages', label: 'صفحات حفظ‌شده' },
    { key: 'last_memorized_page', label: 'آخرین صفحه', render: (row) => row.last_memorized_page || '-' },
    {
      key: 'score',
      label: 'امتیاز',
      sortable: true,
      render: (row) => (row.score !== null && row.score !== undefined ? row.score : '-'),
    },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) => (
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          <Link to={`/reports/learner/${row.id}/edit`} className="btn btn-outline btn-sm">
            ویرایش
          </Link>
          <button type="button" className="btn btn-outline btn-sm" onClick={() => handlePrintCard(row.learner_id)}>
            چاپ کارت گزارش
          </button>
          <button type="button" className="btn btn-danger btn-sm" onClick={() => setDeleteTarget(row)}>
            حذف
          </button>
        </div>
      ),
    },
  ]

  const handleSortChange = (key) => {
    if (key === 'report_date_jalali') {
      setSort((s) => (s === 'newest' ? 'oldest' : 'newest'))
      setPage(1)
    } else if (key === 'score') {
      setSort('score')
      setPage(1)
    }
  }

  return (
    <div>
      <div className="card-header">
        <h2>گزارش‌های هفتگی قرآن‌آموزان</h2>
        <div style={{ display: 'flex', gap: 8 }}>
          {hasPermission('export_reports') ? (
            <button type="button" className="btn btn-outline" onClick={handleExport} disabled={exporting}>
              {exporting ? 'در حال خروجی...' : 'خروجی اکسل'}
            </button>
          ) : null}
          <Link to="/reports/learner/new" className="btn btn-primary">
            افزودن گزارش
          </Link>
        </div>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <form onSubmit={handleSearchSubmit} className="table-toolbar">
          <TextInput
            placeholder="جستجو در توضیحات..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            style={{ minWidth: 200 }}
          />
          <JalaliDatePicker value={dateFrom} onChange={(v) => setDateFrom(v)} placeholder="از تاریخ" />
          <JalaliDatePicker value={dateTo} onChange={(v) => setDateTo(v)} placeholder="تا تاریخ" />
          <Select value={attendance} onChange={(e) => setAttendance(e.target.value)}>
            {ATTENDANCE_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </Select>
          <TextInput
            type="number"
            placeholder="حداقل امتیاز"
            value={scoreMin}
            onChange={(e) => setScoreMin(e.target.value)}
            style={{ width: 110 }}
            min="0"
            max="100"
          />
          <TextInput
            type="number"
            placeholder="حداکثر امتیاز"
            value={scoreMax}
            onChange={(e) => setScoreMax(e.target.value)}
            style={{ width: 110 }}
            min="0"
            max="100"
          />
          <Select
            value={sort}
            onChange={(e) => {
              setSort(e.target.value)
              setPage(1)
            }}
          >
            {SORT_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </Select>
          <button type="submit" className="btn btn-primary btn-sm">
            اعمال فیلتر
          </button>
        </form>

        <DataTable
          columns={columns}
          rows={rows}
          loading={loading}
          meta={meta}
          sort={sort === 'oldest' ? 'report_date_jalali' : sort}
          onSortChange={handleSortChange}
          onPageChange={setPage}
          emptyTitle="گزارشی یافت نشد."
        />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف گزارش"
        message="آیا از حذف این گزارش اطمینان دارید؟"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
