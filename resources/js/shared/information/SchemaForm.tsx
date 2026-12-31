import { useMemo, type ReactNode } from 'react'
import {
  Controller,
  useForm,
  useWatch,
  type Control,
  type FieldError,
  type UseFormRegister,
} from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Info, Loader2, Save } from 'lucide-react'
import { ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { CheckField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { filtered } from '@/shared/lib/formFilters'
import { PickField } from './PickField'
import {
  buildSchema,
  formValues,
  isShown,
  requestBody,
  typingFilter,
  type SchemaField,
  type SchemaValues,
} from './formSchema'

interface SchemaFormProps {
  title: string
  description?: string
  fields: SchemaField[]
  values: Record<string, unknown>
  submitLabel?: string
  onSave?: (body: Record<string, unknown>) => Promise<{ message: string }>
  /** همان فرم برای دیدن («نمای کلی» ِ سوپر ادمین): بی دکمه و هیچ خانه‌ای نوشتنی نیست */
  readOnly?: boolean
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
  readOnly = false,
  children,
}: SchemaFormProps) {
  const schema = useMemo(() => buildSchema(fields), [fields])
  const {
    control,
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
    if (!onSave) return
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
      {!readOnly && (
        <p
          role="note"
          className="flex items-start gap-2 rounded-2xl border px-4 py-3 text-body leading-7 font-semibold"
          style={{
            borderColor: 'color-mix(in srgb, var(--color-brand-500) 35%, transparent)',
            backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 9%, transparent)',
            color: 'var(--text-primary)',
          }}
        >
          <Info size={18} className="mt-1 shrink-0" style={{ color: 'var(--color-brand-600)' }} />
          بعد از پر کردن یا ویرایش اطلاعات، دکمه‌ی «{submitLabel}» را در پایین فرم بزنید تا تغییرات
          ثبت شوند.
        </p>
      )}
      <fieldset
        disabled={readOnly}
        aria-label={readOnly ? 'فقط خواندنی' : undefined}
        className="flex min-w-0 flex-col gap-5"
      >
        <Box
          title="اطلاعات الزامی"
          note={readOnly ? undefined : 'پر کردن همه‌ی این موارد لازم است.'}
          fields={required}
          {...{ register, control, errors }}
        />
        <Box
          title="اطلاعات اختیاری"
          note={readOnly ? undefined : 'این موارد را هر وقت خواستید کامل کنید.'}
          fields={optional}
          {...{ register, control, errors }}
        />
      </fieldset>
      {!readOnly && (
        <button
          type="submit"
          disabled={isSubmitting || disabled}
          className="flex items-center justify-center gap-1.5 self-start rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-60 max-sm:w-full"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          {submitLabel}
        </button>
      )}
    </form>
  )
}

interface BoxProps {
  title: string
  note?: string
  control: Control<SchemaValues>
  fields: SchemaField[]
  register: UseFormRegister<SchemaValues>
  errors: Partial<Record<string, FieldError | (FieldError | undefined)[]>>
}

function Box({ title, note, fields, register, control, errors }: BoxProps) {
  const values = useWatch({ control })
  const shown = fields.filter((field) => isShown(field, values))
  const groups = [...new Set(shown.map((field) => field.group))]

  return (
    <fieldset
      className="flex min-w-0 flex-col gap-5 rounded-2xl border p-4"
      style={{ borderColor: 'var(--border-subtle)' }}
    >
      <legend className="px-2 text-lg font-extrabold" style={{ color: 'var(--color-brand-600)' }}>
        {title}
      </legend>
      {note && (
        <p className="-mt-3 text-small" style={{ color: 'var(--text-tertiary)' }}>
          {note}
        </p>
      )}
      {groups.map((group) => (
        <div key={group} className="flex flex-col gap-3">
          {groups.length > 1 && (
            <h2 className="text-small font-bold" style={{ color: 'var(--text-secondary)' }}>
              {group}
            </h2>
          )}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {shown
              .filter((field) => field.group === group)
              .map((field) => {
                const error = errors[field.name]
                return (
                  <Input
                    key={field.name}
                    field={field}
                    register={register}
                    control={control}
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
  control,
  error,
}: {
  field: SchemaField
  control: Control<SchemaValues>
  register: UseFormRegister<SchemaValues>
  error?: string
}) {
  const registered = register(field.name)
  const filter = typingFilter(field)
  const props = {
    ...registered,
    // نویسه‌ی نامجاز اصلاً تایپ نمی‌شود؛ پیام فقط برای مقدارِ ناقص یا بیرون از بازه می‌ماند
    ...(filter ? { onChange: filtered(filter, registered.onChange) } : {}),
    error,
    disabled: field.readOnly,
  }

  if (field.kind === 'pick') {
    return (
      <Controller
        control={control}
        name={field.name}
        render={({ field: input }) => (
          <PickField
            label={field.label}
            options={field.options ?? []}
            value={Array.isArray(input.value) ? input.value : []}
            onChange={input.onChange}
            error={error}
          />
        )}
      />
    )
  }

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
        <TextAreaField label={field.label} rows={3} maxLength={field.max} {...props} />
      </div>
    )
  }
  if (field.kind === 'select') {
    return (
      <SelectField
        label={field.label}
        options={field.options ?? []}
        placeholder="انتخاب کنید"
        data-auto={field.readOnly || undefined}
        {...props}
      />
    )
  }

  return (
    <TextField
      label={field.label}
      placeholder={field.hint}
      maxLength={field.kind === 'text' ? field.max : undefined}
      data-auto={field.readOnly || undefined}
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
