import { useCallback, useEffect, useRef, useState } from 'react'
import { useInfiniteQuery } from '@tanstack/react-query'

interface Page<T> {
  items: T[]
  meta: { currentPage: number; lastPage: number; total: number }
}

/**
 * جدولِ «infinite scroll» (مرحلهٔ ۱۶ · فاز ۶): صفحه‌ی بعد وقتی گرفته می‌شود که `sentinel` در انتهای جدول به دید نزدیک شود.
 *
 * ردیف‌ها بر اساسِ `keyOf` یکتا می‌شوند: اگر میانِ دو صفحه کسی اضافه یا حذف شود، سرور ممکن است یک ردیف را دو بار بدهد.
 */
export function useInfiniteList<T, P extends Page<T> = Page<T>>(
  queryKey: readonly unknown[],
  fetchPage: (page: number, signal: AbortSignal) => Promise<P>,
  keyOf: (row: T) => string | number,
  options: { refetchInterval?: number } = {},
) {
  const query = useInfiniteQuery({
    ...options,
    queryKey,
    queryFn: ({ pageParam, signal }) => fetchPage(pageParam, signal),
    initialPageParam: 1,
    getNextPageParam: ({ meta }) =>
      meta.currentPage < meta.lastPage ? meta.currentPage + 1 : undefined,
  })
  const { hasNextPage, isFetchingNextPage, fetchNextPage } = query

  // گره در حالت است، نه ref: جدول ممکن است پس از بارگذاری یا عوض‌شدنِ جست‌وجو تازه سوار شود
  const [node, setNode] = useState<HTMLElement | null>(null)
  const sentinel = useCallback((element: HTMLElement | null) => setNode(element), [])
  const busy = useRef(false)

  useEffect(() => {
    busy.current = isFetchingNextPage
  }, [isFetchingNextPage])

  useEffect(() => {
    if (!node || !hasNextPage) return
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting) && !busy.current) {
          busy.current = true
          void fetchNextPage()
        }
      },
      { rootMargin: '400px' },
    )
    observer.observe(node)
    return () => observer.disconnect()
    // با هر صفحه‌ی تازه دوباره وصل می‌شود: اگر جدول هنوز کوتاه‌تر از صفحه است، «دیده شد» دوباره خبر داده نمی‌شود
  }, [node, hasNextPage, fetchNextPage, query.data])

  const seen = new Set<string | number>()
  const rows = (query.data?.pages ?? []).flatMap((page) =>
    page.items.filter((row) => {
      const key = keyOf(row)
      if (seen.has(key)) return false
      seen.add(key)
      return true
    }),
  )

  return {
    rows,
    total: query.data?.pages[0]?.meta.total ?? 0,
    first: query.data?.pages[0],
    sentinel,
    isLoading: query.isLoading,
    isLoadingMore: isFetchingNextPage,
    error: query.error,
    refetch: query.refetch,
  }
}
