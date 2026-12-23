import { defineStore } from 'pinia'
import { computed } from 'vue'
import { db } from '@/api/db'
import type { Client, ClientSource, DanceRole, ID, ISODate, Lead, LeadInterest, LeadStage } from '@/domain/types'
import { diffDays, today } from '@/lib/dates'
import { uid } from '@/lib/format'
import { useIntegrations } from './integrations'

export const LEAD_STAGES: { id: LeadStage; label: string; color: string; hint: string }[] = [
  { id: 'new', label: 'Новая заявка', color: 'var(--sky)', hint: 'Связаться в течение 15 минут' },
  { id: 'contacted', label: 'Связались', color: 'var(--violet)', hint: 'Подобрать группу и время' },
  { id: 'trial_booked', label: 'Записан на пробный', color: 'var(--sun)', hint: 'Напомнить за 3 часа' },
  { id: 'trial_done', label: 'Пробный пройден', color: 'var(--coral)', hint: 'Предложить абонемент' },
  { id: 'won', label: 'Купил абонемент', color: 'var(--ok)', hint: 'Клиент в базе' },
  { id: 'lost', label: 'Отказ', color: 'var(--faint)', hint: 'Причина в комментарии' },
]
export const INTERESTS: Record<LeadInterest, string> = {
  zouk: 'Brazilian Zouk',
  bachata: 'Bachata',
  lambada: 'Lambada',
  lady: 'Zouk Lady Style',
  rent: 'Аренда зала',
  wedding: 'Свадебный танец',
  certificate: 'Подарочный сертификат',
  individual: 'Индивидуальные занятия',
  unknown: 'Помочь с выбором',
}
export const SOURCES: Record<ClientSource, string> = {
  site: 'Сайт',
  telegram: 'Telegram',
  vk: 'ВКонтакте',
  call: 'Звонок',
  friend: 'Рекомендация',
  'walk-in': 'Пришёл сам',
}
const LEAD_VALUE: Record<LeadInterest, number> = { zouk: 5500, bachata: 5500, lambada: 3300, lady: 3300, rent: 4200, wedding: 24000, certificate: 3000, individual: 3500, unknown: 3300 }

export type ClientSegment = 'active' | 'pending' | 'expiring' | 'sleeping' | 'new'

export const useCrm = defineStore('crm', () => {
  const stageLabel = (s: LeadStage) => LEAD_STAGES.find((x) => x.id === s)?.label ?? s

  function createLead(input: { name: string; phone: string; interest: LeadInterest; source?: ClientSource; comment?: string; trial?: { templateId: ID; date: ISODate } }): Lead {
    const now = new Date().toISOString()
    const lead: Lead = {
      id: uid('l'),
      name: input.name.trim(),
      phone: input.phone,
      source: input.source ?? 'site',
      interest: input.interest,
      stage: input.trial ? 'trial_booked' : 'new',
      createdAt: now,
      updatedAt: now,
      comment: input.comment,
      value: LEAD_VALUE[input.interest],
      trial: input.trial,
    }
    db.leads.unshift(lead)
    useIntegrations().emit('lead.created', `Новая заявка: ${lead.name} · ${INTERESTS[lead.interest]}`, {
      lead_id: lead.id,
      name: lead.name,
      phone: lead.phone,
      interest: lead.interest,
      source: lead.source,
      stage: lead.stage,
      trial: lead.trial ?? null,
    })
    return lead
  }

  function moveLead(id: ID, stage: LeadStage, origin: 'ui' | 'amocrm' = 'ui') {
    const lead = db.leads.find((l) => l.id === id)
    if (!lead || lead.stage === stage) return
    const from = lead.stage
    lead.stage = stage
    lead.updatedAt = new Date().toISOString()
    useIntegrations().emit(
      'lead.stage_changed',
      `Этап: ${lead.name} → ${stageLabel(stage)}`,
      { lead_id: lead.id, amo_id: lead.amoId ?? null, from, to: stage, origin },
      { skip: origin === 'amocrm' ? ['amocrm'] : [] },
    )
    if (stage === 'won' && !lead.clientId) convertLead(id)
  }

  function updateLead(id: ID, patch: Partial<Pick<Lead, 'comment' | 'name' | 'phone' | 'interest' | 'value'>>) {
    const lead = db.leads.find((l) => l.id === id)
    if (lead) Object.assign(lead, patch, { updatedAt: new Date().toISOString() })
  }

  function convertLead(id: ID): Client | null {
    const lead = db.leads.find((l) => l.id === id)
    if (!lead) return null
    if (lead.clientId) return db.clients.find((c) => c.id === lead.clientId) ?? null
    const client = addClient({ name: lead.name, phone: lead.phone, source: lead.source, role: 'follower', note: lead.comment })
    lead.clientId = client.id
    return client
  }

  function addClient(input: { name: string; phone: string; source?: ClientSource; role?: DanceRole; email?: string; note?: string }): Client {
    const client: Client = {
      id: uid('c'),
      name: input.name.trim(),
      phone: input.phone,
      email: input.email,
      role: input.role ?? 'follower',
      source: input.source ?? 'walk-in',
      createdAt: new Date().toISOString(),
      tags: [],
      note: input.note,
    }
    db.clients.unshift(client)
    useIntegrations().emit('client.created', `Новый клиент: ${client.name}`, { client_id: client.id, name: client.name, phone: client.phone, source: client.source })
    return client
  }

  function updateClient(id: ID, patch: Partial<Omit<Client, 'id'>>) {
    const c = db.clients.find((x) => x.id === id)
    if (c) Object.assign(c, patch)
  }

  const clientById = computed(() => new Map(db.clients.map((c) => [c.id, c])))

  /** Дата последнего посещения по каждому клиенту */
  const lastVisit = computed(() => {
    const m = new Map<ID, ISODate>()
    for (const e of db.enrollments) {
      if (e.status !== 'attended') continue
      const prev = m.get(e.clientId)
      if (!prev || e.date > prev) m.set(e.clientId, e.date)
    }
    return m
  })

  /** Сегмент клиента для удержания: активный / ждёт активации / истекает / «спящий» / новый */
  function segmentOf(clientId: ID): ClientSegment {
    const subs = db.subscriptions.filter((s) => s.clientId === clientId)
    const active = subs.find((s) => s.status === 'active' || s.status === 'frozen')
    if (active) {
      const daysLeft = active.expiresAt ? diffDays(active.expiresAt, today()) : 99
      return daysLeft <= 5 || active.visitsLeft <= 1 ? 'expiring' : 'active'
    }
    if (subs.some((s) => s.status === 'pending')) return 'pending'
    return subs.length ? 'sleeping' : 'new'
  }

  const funnel = computed(() => {
    const count = (s: LeadStage) => db.leads.filter((l) => l.stage === s).length
    const total = db.leads.length
    const reachedTrial = count('trial_booked') + count('trial_done') + count('won')
    const doneTrial = count('trial_done') + count('won')
    return {
      total,
      inWork: total - count('won') - count('lost'),
      steps: [
        { label: 'Заявки', value: total },
        { label: 'Записались на пробный', value: reachedTrial },
        { label: 'Пришли на пробный', value: doneTrial },
        { label: 'Купили абонемент', value: count('won') },
      ],
      conversion: total ? Math.round((count('won') / total) * 100) : 0,
      pipeline: db.leads.filter((l) => l.stage !== 'won' && l.stage !== 'lost').reduce((s, l) => s + l.value, 0),
    }
  })

  return { stageLabel, createLead, moveLead, updateLead, convertLead, addClient, updateClient, clientById, lastVisit, segmentOf, funnel }
})
