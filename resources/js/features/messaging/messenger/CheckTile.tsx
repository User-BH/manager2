/** تیکِ قاب‌دار، هم‌شکلِ خانه‌های `CheckList` («جزئیات ۶»، بندِ ۲) */
export function CheckTile({
  label,
  checked,
  onChange,
}: {
  label: string
  checked: boolean
  onChange: (checked: boolean) => void
}) {
  return (
    <label
      className="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 text-small font-semibold transition-colors"
      style={{
        borderColor: checked ? 'var(--color-brand-500)' : 'var(--border-default)',
        backgroundColor: checked
          ? 'color-mix(in srgb, var(--color-brand-500) 10%, transparent)'
          : 'var(--surface-base)',
        color: 'var(--text-primary)',
      }}
    >
      <input
        type="checkbox"
        checked={checked}
        onChange={(event) => onChange(event.target.checked)}
        className="h-4 w-4 shrink-0"
      />
      {label}
    </label>
  )
}
