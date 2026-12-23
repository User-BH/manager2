import { useMemo, type ReactNode } from 'react'
import { useForm, type FieldError, type UseFormRegister } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Save } from 'lucide-react'
import { ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { CheckField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import {
  buildSchema,
  formValues,
  requestBody,
  type SchemaField,
  type SchemaValues,
} from './formSchema'

interface SchemaFormProps {
  title: string
  description?: string
  fields: SchemaField[]
  values: Record<string, unknown>
  submitLabel: string
  onSave: (body: Record<string, unknown>) => Promise<{ message: string }>
  /** جایی برای ذخیره نیست (عضوی که هنوز به واحدی وصل نشده): فرم فقط خوانده می‌شود */
  disabled?: boolean
  children?: ReactNode
}

/**
 * یک کادرِ بزرگ با دو کادرِ درونی: «اطلاعات الزامی» و «اطلاعات اختیاری» (سندها: «فیلدهای الزامی و اختیاری جدا … هر کدام
 * در یک کادر، و هر دو درون یک کادر»). خطای سرور روی همان فیلد می‌نشیند.
 */
export function SchemaForm({
  title,
  description,
  fields,
  values,
  submitLabel,
  onSave,
  disabled = false,
  children,
}: SchemaFormProps) {
  const schema = useMemo(() => buildSchema(fields), [fields])
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<SchemaValues>({
    resolver: zodResolver(schema),
    mode: 'onTouched',
    defaultValues: formValues(fields, values),
  })

  async function submit(data: SchemaValues) {
    try {
      const answer = await onSave(requestBody(fields, data))
      toastSuccess(answer.message)
    } catch (err) {
      const known = fields.filter((f) => err instanceof ApiError && err.fieldError(f.name))
      if (known.length === 0) return alertError(err, 'ذخیره نشد.')
      known.forEach((f, index) =>
        setError(
          f.name,
          { message: (err as ApiError).fieldError(f.name) },
          { shouldFocus: index === 0 },
        ),
      )
    }
  }

  const required = fields.filter((field) => field.required || field.beside)
  const optional = fields.filter((field) => !field.required && !field.beside)

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(submit)(event)}
      aria-label={title}
      className="mx-auto flex w-full max-w-4xl flex-col gap-5 rounded-3xl border p-4 sm:p-6"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <header>
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          {title}
        </h1>
        {description && (
          <p className="mt-1 text-xs leading-6" style={{ color: 'var(--text-tertiary)' }}>
            {description}
          </p>
        )}
      </header>
      {children}
      <Box title="اطلاعات الزامی" fields={required} register={register} errors={errors} />
      <Box title="اطلاعات اختیاری" fields={optional} register={register} errors={errors} />
      <button
        type="submit"
        disabled={isSubmitting || disabled}
        className="flex items-center justify-center gap-1.5 self-end rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-60 max-sm:w-full"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        {submitLabel}
      </button>
    </form>
  )
}

interface BoxProps {
  title: string
  fields: SchemaField[]
  register: UseFormRegister<SchemaValues>
  errors: Partial<Record<string, FieldError | (FieldError | undefined)[]>>
}

function Box({ title, fields, register, errors }: BoxProps) {
  const groups = [...new Set(fields.map((field) => field.group))]

  return (
    <fieldset
      className="flex min-w-0 flex-col gap-5 rounded-2xl border p-4"
      style={{ borderColor: 'var(--border-subtle)' }}
    >
      <legend className="px-2 text-sm font-bold" style={{ color: 'var(--color-brand-500)' }}>
        {title}
      </legend>
      {groups.map((group) => (
        <div key={group} className="flex flex-col gap-3">
          {groups.length > 1 && (
            <h2 className="text-xs font-bold" style={{ color: 'var(--text-secondary)' }}>
              {group}
            </h2>
          )}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {fields
              .filter((field) => field.group === group)
              .map((field) => {
                const error = errors[field.name]
                return (
                  <Input
                    key={field.name}
                    field={field}
                    register={register}
                    error={Array.isArray(error) ? error[0]?.message : error?.message}
                  />
                )
              })}
          </div>
        </div>
      ))}
    </fieldset>
  )
}

function Input({
  field,
  register,
  error,
}: {
  field: SchemaField
  register: UseFormRegister<SchemaValues>
  error?: string
}) {
  const props = { ...register(field.name), error, disabled: field.readOnly }

  if (field.kind === 'multi') {
    return (
      <div role="group" aria-label={field.label} className="sm:col-span-2">
        <p className="mb-2 text-xs" style={{ color: 'var(--text-secondary)' }}>
          {field.label}
        </p>
        <div className="grid grid-cols-2 gap-x-3 gap-y-2 sm:grid-cols-4">
          {field.options?.map((option) => (
            <CheckField
              key={option.value}
              label={option.label}
              value={option.value}
              {...register(field.name)}
            />
          ))}
        </div>
      </div>
    )
  }
  if (field.kind === 'textarea') {
    return (
      <div className="sm:col-span-2">
        <TextAreaField label={field.label} rows={3} {...props} />
      </div>
    )
  }
  if (field.kind === 'select') {
    return (
      <SelectField
        label={field.label}
        options={field.options ?? []}
        placeholder="انتخاب کنید"
        {...props}
      />
    )
  }

  return (
    <TextField
      label={field.label}
      placeholder={field.hint}
      inputMode={
        field.kind === 'integer' && (field.min ?? 0) >= 0
          ? 'numeric'
          : field.kind === 'decimal'
            ? 'decimal'
            : undefined
      }
      {...props}
    />
  )
}
