export const ROLE_LABELS = {
  quran_learner: 'قرآن‌آموز',
  teacher: 'مربی',
  branch_manager: 'مسئول شعبه',
  organization_manager: 'مسئول تشکل',
}

export function roleLabel(slug) {
  return ROLE_LABELS[slug] || slug
}
