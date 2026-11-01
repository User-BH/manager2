import { AlertCircle } from 'lucide-react'

/** گزینه‌ی انتخاب‌گرهای فرمِ مالی */
export interface Option {
  value: string
  label: string
}

/** خطای مشترکِ فرم‌های هزینه و درآمد — دکمه‌ها در خودِ هر فرم‌اند (`formContract.test.ts`) */
export function FormError({ message }: { message: string }) {
  return (
    <div
      className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-xs"
      style={{
        backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
        color: 'var(--color-danger)',
      }}
    >
      <AlertCircle size={15} className="shrink-0" />
      {message}
    </div>
  )
}
