import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'

export interface ComplexRow {
  id: number
  name: string
  type: 'residential' | 'commercial'
  typeLabel: string
  units: number
  users: number
  isSuspended: boolean
  suspendedAt: string | null
  suspensionReason: string | null
  primaryManager: string | null
  plan: string | null
  planEndsAt: string | null
}

interface Meta {
  currentPage: number
  lastPage: number
  total: number
}

/** مجتمع‌های سمتِ همین سوپر ادمین (واقعی یا آزمایشی)، با جستجو در سرور؛ «مجتمع‌ها» و «فعال‌سازی دستی پلن» از همین‌اند */
export function useComplexList(q: string, status = '') {
  return useInfiniteList<ComplexRow>(
    queryKeys.system.complexes({ q, status }),
    async (page, signal) => {
      const query = new URLSearchParams({ page: String(page), q, status })
      const { data, meta } = await api<{ data: ComplexRow[]; meta: Meta }>(
        `/system/complexes?${query.toString()}`,
        { signal },
      )
      return { items: data, meta }
    },
    (row) => row.id,
  )
}
