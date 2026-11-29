import { useRouter } from 'vue-router'
import type { ID } from '@/domain/types'
import { fmtDayHuman } from '@/lib/dates'
import type { Session } from '@/stores/schedule'
import { useSchedule } from '@/stores/schedule'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'

/** Единый сценарий записи на занятие: гость → заявка на пробный, ученик → запись по абонементу. */
export function useEnroll() {
  const schedule = useSchedule()
  const auth = useSession()
  const ui = useUi()
  const router = useRouter()

  function enroll(s: Session) {
    if (!auth.clientId) {
      const known = ['zouk', 'bachata', 'lambada', 'lady'] as const
      const interest = known.find((k) => k === s.direction.id) ?? 'unknown'
      ui.openTrial({ interest, templateId: s.template.id, date: s.date, title: `${s.template.title} · ${fmtDayHuman(s.date).toLowerCase()}, ${s.time}` })
      return
    }
    const res = schedule.enroll(auth.clientId, s.key)
    if (res.ok) {
      ui.toast('Вы записаны', `${s.template.title} · ${fmtDayHuman(s.date).toLowerCase()} в ${s.time}. Напомним в Telegram за 3 часа.`)
    } else if (res.reason === 'no_subscription') {
      ui.toast('Нужен абонемент', 'На балансе не осталось свободных занятий', 'warn')
      router.push({ name: 'prices' })
    } else {
      ui.toast('Не получилось записаться', res.message, 'warn')
    }
  }

  function cancel(enrollmentId: ID) {
    schedule.cancelEnrollment(enrollmentId)
    ui.toast('Запись отменена', 'Занятие вернулось на баланс абонемента', 'info')
  }

  return { enroll, cancel }
}
