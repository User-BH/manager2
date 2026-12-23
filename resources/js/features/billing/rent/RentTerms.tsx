import { useFormContext, useWatch } from 'react-hook-form'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'

export interface RentOptions {
  currency: string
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
  payer: values.payer,
  penalty_type: values.penalty_type || null,
  penalty_value: values.penalty_type ? values.penalty_value : null,
})

export function RentTermsFields({ currency, penalties }: RentOptions) {
  const {
    register,
    control,
    formState: { errors },
  } = useFormContext<RentTermsValues>()
  const penalty = useWatch({ control, name: 'penalty_type' })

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
      {penalty && (
        <TextField
          label={penalty === 'fixed' ? `مبلغ جریمه (${currency})` : 'درصد جریمه'}
          type="number"
          step="any"
          min={0}
          error={errors.penalty_value?.message}
          {...register('penalty_value')}
        />
      )}
    </>
  )
}
