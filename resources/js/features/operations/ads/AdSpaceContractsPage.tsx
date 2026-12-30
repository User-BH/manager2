import { useState } from 'react'
import { useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { isoTodayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate } from '../communityParts'
import { ContractFiles } from './AdFiles'
import { AdHistoryBox } from './AdHistoryBox'
import { contractBlock, outsidePlaces, type AdContract, type AdSpace } from './adParts'
import { BookingForm } from './BookingForm'
import { ContractCard } from './ContractCard'

/** «مشاهده» ِ قراردادهای بیرون از مجتمع: هر قرارداد یک کارت، «قرارداد تازه» و تاریخچه‌ی کامل («جزئیات ۶»، بندِ ۱) */
export function AdSpaceContractsPage() {
  const { id = '' } = useParams()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.spaceContracts(id),
    queryFn: ({ signal }) =>
      api<{ space: AdSpace; data: AdContract[] }>(
        `/ad-spaces/${encodeURIComponent(id)}/contracts`,
        { signal },
      ),
  })
  useDocumentTitle('قراردادهای بیرون از مجتمع')

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        {data ? (
          <Contracts space={data.space} contracts={data.data} />
        ) : (
          <PageHeader title="قراردادهای بیرون از مجتمع" back={`/ad-spaces/${id}`} />
        )}
        {isLoading && <CardListSkeleton items={3} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        <AdHistoryBox<AdContract>
          path={`/ad-spaces/contracts?space=${encodeURIComponent(id)}`}
          noun="قرارداد"
          empty="هنوز قراردادی ثبت نشده است."
          present={(row) => ({
            id: row.id,
            title: row.brand,
            badge: { label: row.statusLabel, color: row.statusColor },
            range: `${row.startLabel} تا ${row.endLabel}`,
            amountRial: row.amountRial,
            body: <HistoryContract contract={row} />,
          })}
        />
      </div>
    </FeatureGate>
  )
}

/** در تاریخچه قرارداد فقط خوانده می‌شود، جز ثبتِ دریافتیِ مانده */
function HistoryContract({ contract }: { contract: AdContract }) {
  return (
    <ContractCard contract={{ ...contract, canEdit: false }}>
      {(contract.files?.length ?? 0) > 0 && <ContractFiles contract={contract} readOnly />}
    </ContractCard>
  )
}

type FormState = { contract: AdContract | null; from?: string; copy?: AdContract }

function Contracts({ space, contracts }: { space: AdSpace; contracts: AdContract[] }) {
  // پیوندِ «قرارداد از این روز» ِ زمان‌بندی و «ویرایش» ِ فهرستِ قراردادها همین‌جا باز می‌شوند
  const [params, setParams] = useSearchParams()
  const [form, setForm] = useState<FormState | null>(null)
  const from = params.get('from') ?? undefined
  const blocked = contractBlock(space)
  // فضایی که امروز پر است برای روزِ خالیِ بعد هنوز قرارداد می‌پذیرد
  const later = space.isActive && outsidePlaces(space) > 0 && space.priceRial !== null
  const asked = contracts.find((row) => String(row.id) === params.get('edit') && row.canEdit)
  const open: FormState | null =
    form ??
    (asked
      ? { contract: asked }
      : params.get('book') !== null && (blocked === null || (from !== undefined && later))
        ? { contract: null, from }
        : null)
  const close = () => {
    setForm(null)
    setParams({}, { replace: true })
  }

  return (
    <>
      <PageHeader
        title="قراردادهای بیرون از مجتمع"
        text={`${space.name}؛ شماره‌ی تماس قراردادهای جاری و آینده خودکار به دفترچه تلفن اضافه می‌شود.`}
        back={`/ad-spaces/${space.id}`}
      >
        <ActionButton
          label="قرارداد تازه"
          icon={<Plus size={14} />}
          blocked={blocked}
          onClick={() => setForm({ contract: null })}
        />
      </PageHeader>
      <Card title="قراردادها">
        {contracts.length === 0 && (
          <EmptyState message="کارتی برای نمایش نیست." hint="قراردادهای قبلی در تاریخچه است." />
        )}
        <ul aria-label="قراردادها" className="flex flex-col gap-3">
          {contracts.map((contract) => (
            <ContractCard
              key={contract.id}
              contract={contract}
              removable
              onEdit={() => setForm({ contract })}
              onRenew={
                later && contract.canEdit
                  ? () =>
                      setForm({ contract: null, from: nextDay(contract.endsOn), copy: contract })
                  : undefined
              }
            >
              <ContractFiles contract={contract} />
            </ContractCard>
          ))}
        </ul>
      </Card>
      {open && (
        <Modal
          open
          title={open.contract ? `قرارداد ${open.contract.brand}` : `قرارداد ${space.name}`}
          onClose={close}
        >
          <BookingForm
            key={open.contract?.id ?? open.copy?.id ?? 'new'}
            space={space}
            booking={open.contract}
            from={open.from}
            copy={open.copy}
            onDone={close}
          />
        </Modal>
      )}
    </>
  )
}

/** تمدید از فردای پایانِ قرارداد، یا از امروز اگر گذشته */
function nextDay(iso: string): string {
  const next = new Date(Date.parse(`${iso}T00:00:00Z`) + 86_400_000).toISOString().slice(0, 10)
  const today = isoTodayInTehran()
  return next > today ? next : today
}
