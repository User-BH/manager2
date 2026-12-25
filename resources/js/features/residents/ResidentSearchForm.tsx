import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useAutoFocus } from '@/shared/hooks'

const searchSchema = z.object({ search: z.string().trim().max(60) })

/** «دکمه جستجو … بعد از نوشتن باید روی دکمه جستجو بزند»: با هر حرف چیزی فرستاده نمی‌شود */
export function ResidentSearchForm({
  search,
  onSearch,
}: {
  search: string
  onSearch: (value: string) => void
}) {
  const box = useAutoFocus<HTMLFormElement>(search === '')
  const { register, handleSubmit } = useForm({
    resolver: zodResolver(searchSchema),
    defaultValues: { search },
  })

  return (
    <form
      role="search"
      ref={box}
      onSubmit={handleSubmit((values) => onSearch(values.search))}
      className="flex gap-2"
    >
      <input
        {...register('search')}
        maxLength={60}
        aria-label="نام، شماره تلفن یا شماره واحد"
        placeholder="نام، شماره تلفن یا شماره واحد"
        className="field min-w-0 flex-1 rounded-xl px-4 py-3 text-body"
      />
      <button
        type="submit"
        className="rounded-xl px-6 text-body font-bold text-white"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        جستجو
      </button>
    </form>
  )
}
