import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { toEnglishDigits } from '@/shared/lib/format'
import { personNamePart } from '@/shared/lib/personName'
import { optionalNationalId } from '@/shared/lib/validation'
import { PhoneField } from './PhoneField'
import type { ProfileFields } from './types'

/**
 * فرمِ «اطلاعات شخصی» (سندِ «اطلاعات کاربری»، بندِ ۲؛ مرحلهٔ ۱۶ · فاز ۴): نام، نام خانوادگی، موبایل، تاریخِ تولد و کدِ ملی.
 *
 * سه فیلدِ اول از ثبت‌نام پر می‌آیند. تا هر پنج پر نشوند هیچ امکانی از هیچ داشبوردی باز نیست (`DashboardLock`، سرور)؛
 * خالی‌کردنِ تاریخِ تولد یا کدِ ملی ممکن است و قفل را برمی‌گرداند — پس پیش از ذخیره همین گفته می‌شود. موبایل با «ذخیره»
 * نمی‌رود و راهِ خودش را دارد (`PhoneField`).
 */
const schema = z.object({
  first_name: personNamePart('نام'),
  last_name: personNamePart('نام خانوادگی'),
  national_id: optionalNationalId,
  birth_date: z
    .string()
    .refine((value) => !value || !Number.isNaN(Date.parse(value)), 'تاریخ تولد معتبر نیست.')
    .refine(
      (value) => !value || new Date(value) < new Date(),
      'تاریخ تولد نمی‌تواند در آینده باشد.',
    ),
})

type Values = z.infer<typeof schema>

export function PersonalInfoForm({
  profile,
  onSaved,
}: {
  profile: ProfileFields
  onSaved: () => void
}) {
  const {
    register,
    control,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    mode: 'onTouched',
    defaultValues: {
      first_name: profile.firstName ?? '',
      last_name: profile.lastName ?? '',
      national_id: profile.nationalId ?? '',
      birth_date: profile.birthDate ?? '',
    },
  })

  async function onSubmit(values: Values) {
    const complete = Boolean(values.national_id && values.birth_date)
    if (!complete && profile.personalMissing.length === 0) {
      const confirmed = await confirmAction({
        title: 'اطلاعاتِ لازم خالی شود؟',
        text: 'بی تاریخِ تولد و کدِ ملی، امکاناتِ همه‌ی داشبوردهای شما تا تکمیلِ دوباره بسته می‌شود.',
        confirmLabel: 'خالی کن',
        danger: true,
      })
      if (!confirmed) return
    }

    try {
      await api('/profile', {
        method: 'PUT',
        body: {
          first_name: values.first_name,
          last_name: values.last_name,
          // خالی یعنی null، نه رشته‌ی خالی
          national_id: values.national_id ? toEnglishDigits(values.national_id) : null,
          birth_date: values.birth_date || null,
        },
      })
      toastSuccess(
        complete
          ? 'اطلاعات شخصی ذخیره شد.'
          : 'ذخیره شد؛ داشبورد پس از تکمیلِ تاریخِ تولد و کدِ ملی باز می‌شود.',
      )
      onSaved()
    } catch (error) {
      if (error instanceof ApiError) {
        // خطای هر فیلد زیر همان فیلد بنشیند، نه فقط در یک دیالوگ
        Object.entries(error.errors).forEach(([field, messages]) => {
          setError(field as keyof Values, { message: messages[0] })
        })
      }
      alertError(error, 'ذخیره‌ی اطلاعات شخصی ممکن نشد.')
    }
  }

  return (
    <Card
      title="اطلاعات شخصی"
      subtitle="همه‌ی فیلدهای این فرم لازم‌اند؛ تا تکمیلِ آن، امکاناتِ داشبورد باز نمی‌شود."
      delay={0.05}
    >
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
        {profile.personalMissing.length > 0 && (
          <p
            role="status"
            className="rounded-xl px-3.5 py-2.5 text-[12.5px] leading-6"
            style={{
              backgroundColor: 'color-mix(in srgb, var(--state-warning) 12%, transparent)',
              color: 'var(--text-primary)',
            }}
          >
            {profile.needsName && `نامِ فعلیِ حساب «${profile.name}» است؛ دو بخشش را جدا بنویسید. `}
            هنوز مانده: {profile.personalMissing.join('، ')}.
          </p>
        )}
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <TextField
            label="نام"
            autoComplete="given-name"
            error={errors.first_name?.message}
            {...register('first_name')}
          />
          <TextField
            label="نام خانوادگی"
            autoComplete="family-name"
            error={errors.last_name?.message}
            {...register('last_name')}
          />
          <PhoneField
            key={profile.phone ?? 'none'}
            currentPhone={profile.phone}
            onChanged={onSaved}
          />
          <Controller
            control={control}
            name="birth_date"
            render={({ field }) => (
              <JalaliDatePicker
                label="تاریخ تولد"
                value={field.value ?? ''}
                onChange={field.onChange}
                error={errors.birth_date?.message}
                maxToday
                opens="bottom"
              />
            )}
          />
          <TextField
            label="کد ملی"
            inputMode="numeric"
            maxLength={10}
            dir="ltr"
            error={errors.national_id?.message}
            {...register('national_id')}
          />
        </div>

        <button
          type="submit"
          disabled={isSubmitting}
          className="flex w-fit items-center gap-1.5 rounded-xl px-5 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره اطلاعات شخصی
        </button>
      </form>
    </Card>
  )
}
