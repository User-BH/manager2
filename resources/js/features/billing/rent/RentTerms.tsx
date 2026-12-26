import { useFormContext, useWatch } from 'react-hook-form'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { RialField } from '../billParts'

export interface RentOptions {
  currency: string
  /** یک واحدِ پولِ مجتمع چند ریال است؛ همه‌ی فرم‌های اجاره به ریال‌اند */
  rialRate: number
  penalties: { value: string; label: string }[]
}

/** پرداخت‌کننده و جریمه — در صدور، اصلاح و صدورِ خودکارِ اجاره‌بها یکی است */
export const termsShape = {
  payer: z.string().min(1, 'پرداخت‌کننده را انتخاب کنید'),
  penalty_type: z.string(),
  penalty_value: z.string(),
}

export interface RentTermsValues {
  payer: string
  penalty_type: string
  penalty_value: string
}

/** بدنه‌ی همین فیلدها برای سرور */
export const termsBody = (values: RentTermsValues) => ({
  // مبلغ‌ها ریال‌اند و سرور یک بار به واحدِ پولِ مجتمع برمی‌گرداند (`AmountsInRial`)
  amounts_in: 'rial',
  payer: values.payer,
  penalty_type: values.penalty_type || null,
  penalty_value: values.penalty_type ? values.penalty_value : null,
})

export function RentTermsFields({ penalties }: Pick<RentOptions, 'penalties'>) {
  const {
    register,
    control,
    formState: { errors },
  } = useFormContext<RentTermsValues>()
  const [penalty, value] = useWatch({ control, name: ['penalty_type', 'penalty_value'] })

  return (
    <>
      <SelectField
        label="پرداخت‌کننده"
        options={[
          { value: 'tenant', label: 'مستأجر' },
          { value: 'owner', label: 'مالک' },
        ]}
        error={errors.payer?.message}
        {...register('payer')}
      />
      <SelectField
        label="جریمه‌ی دیرکرد"
        placeholder="بدون جریمه"
        options={penalties}
        error={errors.penalty_type?.message}
        {...register('penalty_type')}
      />
      {penalty === 'fixed' ? (
        <RialField
          key="rial"
          label="مبلغ جریمه (ریال)"
          amount={value}
          error={errors.penalty_value?.message}
          {...register('penalty_value')}
        />
      ) : penalty ? (
        <TextField
          key="percent"
          label="درصد جریمه"
          type="number"
          step="any"
          min={0}
          error={errors.penalty_value?.message}
          {...register('penalty_value')}
        />
      ) : null}
    </>
  )
}
