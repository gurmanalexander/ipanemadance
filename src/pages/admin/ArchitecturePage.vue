<script setup lang="ts">
import PageHead from '@/components/PageHead.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'

// «Под капотом»: архитектура, стек, модель данных, контракт API, план и риски.
// Все сроки и суммы — предварительные оценки до аудита существующих систем.

const NOW_VS_PROD: { icon: IconName; title: string; now: string; prod: string }[] = [
  { icon: 'database', title: 'Данные', now: 'Реактивное хранилище в браузере, сохраняется в localStorage. Демо-данные генерируются от сегодняшней даты.', prod: 'PostgreSQL. Те же сущности из src/domain/types.ts становятся таблицами и API-ресурсами.' },
  { icon: 'code', title: 'Бизнес-логика', now: 'Pinia-сторы: запись, списание занятий, проверка конфликтов зала, расчёт аренды.', prod: 'Переезжает на сервер в доменные модули. Сторы остаются тонким кэшем поверх REST.' },
  { icon: 'plug', title: 'Интеграции', now: 'Шина событий и «воркер» на таймерах: повторы, ключи идемпотентности, мёртвая очередь.', prod: 'Таблица outbox + очереди Redis. Формат событий и журнал доставок уже спроектированы.' },
  { icon: 'layers', title: 'Интерфейс', now: 'Vue 3 + TypeScript: сайт, кабинет ученика и CRM в одном приложении.', prod: 'Переиспользуется целиком. Меняется один слой — src/api: мутации хранилища заменяются HTTP-вызовами.' },
]

const STACK: { icon: IconName; title: string; tag: string; why: string }[] = [
  { icon: 'code', title: 'Laravel 12 · PHP 8.4', tag: 'Бэкенд', why: 'Модульный монолит: очереди, планировщик, политики доступа и миграции из коробки. Один разработчик закрывает весь цикл.' },
  { icon: 'database', title: 'PostgreSQL', tag: 'Данные', why: 'Транзакции и ограничения целостности. Запрет пересечения броней — на уровне базы (exclusion constraint), а не только в коде.' },
  { icon: 'refresh', title: 'Redis + Horizon', tag: 'Очереди', why: 'Доставка вебхуков, повторы с паузой, блокировки слотов. Horizon показывает состояние очередей без самописных панелей.' },
  { icon: 'layers', title: 'Vue 3 · TypeScript · Pinia · Vite', tag: 'Фронтенд', why: 'Этот прототип и есть будущий фронтенд. Общие типы домена, один UI-кит для сайта, кабинета и CRM.' },
  { icon: 'shield', title: 'Sanctum + роли', tag: 'Доступ', why: 'Cookie-сессии для SPA, токены для бота. Роли: ученик, преподаватель, администратор, владелец.' },
  { icon: 'check-circle', title: 'Pest + Playwright', tag: 'Тесты', why: 'Модульные тесты на деньги и расписание, контрактные — на вебхуки, сквозные — на запись и оплату.' },
  { icon: 'rocket', title: 'Docker · GitHub Actions', tag: 'Доставка', why: 'Одинаковое окружение локально и на сервере. Тесты и выкладка по кнопке, откат на предыдущий образ.' },
  { icon: 'eye', title: 'Sentry · структурные логи', tag: 'Наблюдаемость', why: 'Каждая ошибка и каждый вебхук — с идентификатором события. Алерт в Telegram, если очередь растёт или копятся сбои.' },
  { icon: 'copy', title: 'Бэкапы', tag: 'Сохранность', why: 'Ежедневный дамп и непрерывный архив журнала в объектное хранилище. Восстановление проверяется по расписанию.' },
]

const MODEL: { group: string; color: string; tables: { name: string; note: string; fields: string[] }[] }[] = [
  {
    group: 'Клиенты и продажи',
    color: 'var(--sky)',
    tables: [
      { name: 'clients', note: 'Клиентская база', fields: ['id', 'name · phone · email', 'role: leader | follower', 'source · tags', 'telegram_chat_id'] },
      { name: 'leads', note: 'Заявки и воронка', fields: ['id', 'stage · interest · source', 'value', '→ client_id', 'amo_id — сделка в amoCRM'] },
    ],
  },
  {
    group: 'Расписание',
    color: 'var(--brand)',
    tables: [
      { name: 'class_templates', note: 'Недельная сетка', fields: ['id', 'direction · level · kind', 'weekday · start · duration', 'capacity', '→ hall_id, teachers[]'] },
      { name: 'enrollments', note: 'Записи и посещения', fields: ['id', '→ template_id + date', '→ client_id', 'status: booked | attended | missed | cancelled', 'unique (template, date, client)'] },
    ],
  },
  {
    group: 'Абонементы и деньги',
    color: 'var(--violet)',
    tables: [
      { name: 'plans', note: 'Тарифы', fields: ['id', 'kind: trial | pack', 'visits · days', 'price'] },
      { name: 'subscriptions', note: 'Абонементы клиентов', fields: ['id', '→ client_id, plan_id', 'visits_left / visits_total', 'activate_by · expires_at', 'status · frozen_at'] },
      { name: 'payments', note: 'Платежи', fields: ['id', 'amount · method · purpose', 'status: pending | succeeded | refunded', 'provider_payment_id', '→ client_id'] },
    ],
  },
  {
    group: 'Залы',
    color: 'var(--sun)',
    tables: [
      { name: 'halls', note: 'Залы и тарифы', fields: ['id', 'name · area · capacity', 'price_per_hour', 'peak_price_per_hour'] },
      { name: 'bookings', note: 'Аренда', fields: ['id', '→ hall_id', 'date · start_hour · end_hour', 'status · price · source', 'external_id — бронь в Bukza'] },
    ],
  },
  {
    group: 'Интеграции',
    color: 'var(--teal)',
    tables: [
      { name: 'outbox_events', note: 'Доменные события', fields: ['id', 'type · payload (jsonb)', 'created_at', 'пишется в транзакции с изменением'] },
      { name: 'webhook_deliveries', note: 'Журнал исходящих', fields: ['id', '→ event_id, integration', 'status · attempts · next_retry_at', 'idempotency_key · signature', 'response_code · duration_ms'] },
      { name: 'inbound_webhooks', note: 'Журнал входящих', fields: ['id', 'provider · event_type', 'idempotency_key (unique)', 'payload (jsonb) · processed_at'] },
    ],
  },
]

const API: { method: 'GET' | 'POST' | 'PATCH' | 'DELETE'; path: string; what: string; who: string }[] = [
  { method: 'GET', path: '/api/schedule?from=&to=', what: 'Занятия на период: свободные места, баланс партнёров и партнёрш', who: 'все' },
  { method: 'POST', path: '/api/enrollments', what: 'Запись на занятие: проверка мест и остатка абонемента', who: 'ученик, админ' },
  { method: 'DELETE', path: '/api/enrollments/{id}', what: 'Отмена записи не позднее чем за 3 часа, занятие возвращается', who: 'ученик, админ' },
  { method: 'POST', path: '/api/attendance', what: 'Отметка посещения: списание занятия, активация абонемента', who: 'админ' },
  { method: 'POST', path: '/api/leads', what: 'Заявка с сайта или из бота → событие lead.created', who: 'все' },
  { method: 'PATCH', path: '/api/leads/{id}', what: 'Смена этапа воронки, синхронизация с amoCRM', who: 'админ' },
  { method: 'GET', path: '/api/clients/{id}', what: 'Карточка клиента: абонементы, визиты, платежи', who: 'админ' },
  { method: 'POST', path: '/api/payments', what: 'Создание платежа в ЮKassa с заголовком Idempotency-Key', who: 'ученик, админ' },
  { method: 'GET', path: '/api/halls/{id}/slots?date=', what: 'Занятость зала: занятия, брони, свободные часы и цена', who: 'все' },
  { method: 'POST', path: '/api/bookings', what: 'Бронь зала с блокировкой слота на время оплаты', who: 'все' },
  { method: 'POST', path: '/api/webhooks/{provider}', what: 'Входящие вебхуки: подпись → дедупликация → обработчик', who: 'amoCRM, Bukza, ЮKassa, Telegram' },
  { method: 'POST', path: '/api/admin/deliveries/{id}/retry', what: 'Повтор доставки из мёртвой очереди с тем же ключом', who: 'админ' },
]
const METHOD_TONE = { GET: 'badge-info', POST: 'badge-ok', PATCH: 'badge-warn', DELETE: 'badge-bad' } as const

const WEEKS = 15
const PHASES: { n: number; title: string; start: number; min: number; max: number; color: string; result: string }[] = [
  { n: 0, title: 'Аудит и доступы', start: 0, min: 1, max: 1, color: 'var(--faint)', result: 'Доступы к API amoCRM, Bukza и платежам, карта текущих процессов, уточнённая оценка.' },
  { n: 1, title: 'Ядро, расписание и запись', start: 1, min: 3, max: 4, color: 'var(--brand)', result: 'Живое расписание вместо картинки, запись онлайн, кабинет ученика, отметка посещений.' },
  { n: 2, title: 'Абонементы и онлайн-оплата', start: 5, min: 2, max: 3, color: 'var(--violet)', result: 'Покупка абонемента на сайте, списание занятий, заморозка, чеки.' },
  { n: 3, title: 'Аренда залов и Bukza', start: 8, min: 2, max: 2, color: 'var(--sun)', result: 'Единый календарь занятости, двусторонняя синхронизация броней.' },
  { n: 4, title: 'CRM и amoCRM', start: 10, min: 2, max: 3, color: 'var(--sky)', result: 'Воронка заявок, синхронизация этапов в обе стороны, сегменты для удержания.' },
  { n: 5, title: 'Аналитика, уведомления, запуск', start: 13, min: 2, max: 2, color: 'var(--ok)', result: 'Дашборд владельца, напоминания в Telegram, перенос базы, обучение администраторов.' },
]

const RISKS: { risk: string; impact: string; fix: string; level: 'высокий' | 'средний' }[] = [
  { risk: 'Лимиты и нестабильность внешних API', impact: 'Заявки и брони доходят с задержкой или теряются', fix: 'Очередь с повторами и мёртвой очередью, ограничение частоты запросов, алерты, ежедневная сверка.', level: 'высокий' },
  { risk: 'Расхождение данных между системами', impact: 'Двойная бронь зала, сделка в amoCRM не совпадает с платформой', fix: 'Один источник правды на каждую сущность, ключи идемпотентности, пометка источника изменения, сверка.', level: 'высокий' },
  { risk: 'Перенос клиентской базы и остатков абонементов', impact: 'Ученик приходит, а его занятия «пропали»', fix: 'Пробный импорт, отчёт о расхождениях, период параллельной работы со старым учётом, возможность ручной правки с аудитом.', level: 'высокий' },
  { risk: '152-ФЗ и персональные данные', impact: 'Штрафы и претензии', fix: 'Хранение в РФ, согласие в формах, минимум собираемых данных, разграничение доступа, журнал обращений к карточкам.', level: 'средний' },
  { risk: 'Платежи и 54-ФЗ', impact: 'Оплата прошла, а услуга не выдана; не выбит чек', fix: 'Услуга выдаётся только по подписанному вебхуку, чеки через провайдера, сценарии возврата покрыты тестами.', level: 'средний' },
  { risk: 'Один разработчик (bus factor = 1)', impact: 'Остановка развития при его отсутствии', fix: 'Документация решений, типовой стек, тесты и CI, инфраструктура как код, доступы у компании, а не у человека.', level: 'средний' },
]

const SECURITY: { title: string; text: string }[] = [
  { title: 'Роли и политики доступа', text: 'Ученик видит только своё; администратор не меняет цены и роли; владелец видит финансы.' },
  { title: 'Аудит-лог действий', text: 'Кто и когда списал занятие, изменил абонемент, отменил бронь или вернул платёж.' },
  { title: 'Секреты под замком', text: 'Ключи API зашифрованы и лежат вне репозитория, ротация без остановки сервиса.' },
  { title: 'Проверка подписей вебхуков', text: 'Запрос без верной подписи или с просроченной меткой времени отклоняется.' },
  { title: 'Ограничение частоты запросов', text: 'Формы заявок, вход и API защищены от перебора и спама.' },
  { title: 'Бэкапы и восстановление', text: 'Ежедневные копии, проверка восстановления по расписанию, понятный план действий при аварии.' },
  { title: 'Минимизация персональных данных', text: 'Храним только нужное для записи и оплаты; платёжные данные карт на нашу сторону не попадают.' },
  { title: 'Обновления и зависимости', text: 'Автоматическая проверка уязвимостей в зависимостях при каждой сборке.' },
]
const TOC = [{ id: 'arch', label: 'Схема' }, { id: 'stack', label: 'Стек' }, { id: 'data', label: 'Данные' }, { id: 'api', label: 'API' }, { id: 'roadmap', label: 'План' }, { id: 'risks', label: 'Риски' }, { id: 'security', label: 'Безопасность' }]
function jump(id: string) {
  document.getElementById(`sec-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}
</script>

<template>
  <div class="mx-auto max-w-[1040px]">
    <PageHead title="Под капотом" subtitle="Как устроен этот прототип и как он превращается в боевую платформу: архитектура, стек, модель данных, план работ и риски. Сроки и суммы — предварительные, до аудита существующих систем." />
    <nav class="scroll-x -mx-4 mb-4 px-4 sm:mx-0 sm:px-0" aria-label="Разделы страницы">
      <div class="flex w-max gap-2">
        <button v-for="t in TOC" :key="t.id" class="chip" @click="jump(t.id)">{{ t.label }}</button>
      </div>
    </nav>

    <!-- что это -->
    <section class="card card-pad">
      <p class="eyebrow">Прототип сегодня → продукт завтра</p>
      <h2 class="mt-2 text-xl font-bold">Интерфейс настоящий, бэкенд — в браузере</h2>
      <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted">Всё, что вы видите, работает без сервера: данные живут в браузере, а вместо amoCRM, Bukza и ЮKassa отвечают симуляторы. Это сделано намеренно — так можно проверить сценарии и согласовать продукт до первой строчки серверного кода. При переходе на боевой бэкенд меняется один слой.</p>
      <div class="m-rail mt-5 grid gap-3 md:grid-cols-2" style="--rail-w: 84%">
        <div v-for="x in NOW_VS_PROD" :key="x.title" class="rounded-2xl border border-line bg-surface-2 p-4">
          <div class="flex items-center gap-2.5"><span class="grid h-9 w-9 place-items-center rounded-xl bg-brand/12 text-brand-ink"><UiIcon :name="x.icon" /></span><b class="text-sm">{{ x.title }}</b></div>
          <dl class="mt-3 grid gap-2 text-[13px] leading-relaxed">
            <div class="flex gap-2.5"><dt class="w-[62px] shrink-0 pt-px text-[11px] font-bold uppercase tracking-wider text-faint">Сейчас</dt><dd class="text-muted">{{ x.now }}</dd></div>
            <div class="flex gap-2.5"><dt class="w-[62px] shrink-0 pt-px text-[11px] font-bold uppercase tracking-wider text-ok">В бою</dt><dd>{{ x.prod }}</dd></div>
          </dl>
        </div>
      </div>
    </section>

    <!-- схема -->
    <section id="sec-arch" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Архитектура</p>
      <h2 class="mt-2 text-xl font-bold">Модульный монолит и шина событий</h2>
      <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted">Один сервис, одна база, чёткие границы модулей. Внешние системы никогда не вызываются внутри пользовательского запроса: действие фиксируется, событие уходит в очередь, доставка идёт в фоне.</p>
      <div class="card mt-4 overflow-hidden">
        <p class="flex items-center gap-1.5 px-4 pt-3 text-xs text-faint md:hidden"><UiIcon name="arrow-right" :size="13" /> схему можно листать вбок</p>
        <div class="scroll-x p-3 sm:p-5">
          <svg class="arch block h-auto w-full min-w-[900px]" viewBox="0 0 1040 372" role="img" aria-label="Схема архитектуры: клиенты обращаются к Laravel API, API — к ядру домена; ядро хранит данные в PostgreSQL и Redis; исходящие события идут во внешние системы через outbox и воркеры, входящие вебхуки проходят проверку подписи и дедупликацию">
            <defs>
              <marker v-for="m in ['', '-hot', '-cool']" :id="`arch-arrow${m}`" :key="m" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0 0 10 5 0 10z" :class="`head${m}`" /></marker>
            </defs>

            <text x="20" y="24" class="cap">Клиенты</text>
            <text x="220" y="24" class="cap">API</text>
            <text x="400" y="24" class="cap">Ядро домена</text>
            <text x="672" y="24" class="cap">Шина событий</text>
            <text x="880" y="24" class="cap">Внешние системы</text>

            <!-- клиенты -->
            <g v-for="(c, i) in [['Сайт и кабинет', 'Vue 3 · ученики'], ['CRM', 'Vue 3 · администраторы'], ['Telegram-бот', 'запись и уведомления']]" :key="c[0]">
              <rect x="20" :y="40 + i * 72" width="160" height="60" rx="14" class="box" />
              <text x="36" :y="65 + i * 72" class="t">{{ c[0] }}</text>
              <text x="36" :y="84 + i * 72" class="s">{{ c[1] }}</text>
              <path :d="`M180 ${70 + i * 72}H216`" class="line" marker-end="url(#arch-arrow)" />
            </g>

            <!-- API -->
            <rect x="220" y="40" width="140" height="204" rx="14" class="box" />
            <text x="236" y="66" class="t">Laravel API</text>
            <text v-for="(l, i) in ['REST · JSON', 'Sanctum: сессии', 'и токены', 'Роли и политики', 'Валидация', 'Rate limiting']" :key="l" x="236" :y="92 + i * 22" class="s">{{ l }}</text>
            <path d="M360 142H396" class="line" marker-end="url(#arch-arrow)" />

            <!-- ядро -->
            <rect x="400" y="40" width="240" height="204" rx="14" class="box core" />
            <text x="416" y="66" class="t">Модульный монолит</text>
            <g v-for="(m, i) in ['Расписание', 'CRM и лиды', 'Абонементы', 'Аренда залов', 'Платежи', 'Уведомления']" :key="m">
              <rect :x="412 + (i % 2) * 112" :y="80 + Math.floor(i / 2) * 44" width="104" height="34" rx="10" class="pill" />
              <text :x="464 + (i % 2) * 112" :y="102 + Math.floor(i / 2) * 44" text-anchor="middle" class="p">{{ m }}</text>
            </g>
            <text x="416" y="230" class="s">транзакции · доменные события</text>

            <!-- шина: исходящие -->
            <path d="M640 92H668" class="line hot" marker-end="url(#arch-arrow-hot)" />
            <rect x="672" y="56" width="176" height="72" rx="14" class="box hotbox" />
            <text x="688" y="80" class="t">Outbox → воркеры</text>
            <text x="688" y="99" class="s">подпись · Idempotency-Key</text>
            <text x="688" y="116" class="s">повторы с паузой → DLQ</text>
            <path d="M848 92H876" class="line hot" marker-end="url(#arch-arrow-hot)" />

            <!-- шина: входящие -->
            <path d="M880 192H852" class="line cool" marker-end="url(#arch-arrow-cool)" />
            <rect x="672" y="156" width="176" height="72" rx="14" class="box coolbox" />
            <text x="688" y="180" class="t">Входящие вебхуки</text>
            <text x="688" y="199" class="s">проверка подписи</text>
            <text x="688" y="216" class="s">дедупликация → обработчик</text>
            <path d="M672 192H644" class="line cool" marker-end="url(#arch-arrow-cool)" />

            <!-- внешние системы -->
            <g v-for="(e, i) in [['amoCRM', 'воронка продаж'], ['Bukza', 'брони залов'], ['ЮKassa', 'платежи и чеки'], ['Telegram', 'сообщения']]" :key="e[0]">
              <rect x="880" :y="40 + i * 53" width="140" height="45" rx="12" class="box" />
              <text x="896" :y="60 + i * 53" class="t">{{ e[0] }}</text>
              <text x="896" :y="76 + i * 53" class="s">{{ e[1] }}</text>
            </g>

            <!-- инфраструктура -->
            <path d="M457 244V286" class="line" marker-end="url(#arch-arrow)" />
            <path d="M583 244V286" class="line" marker-end="url(#arch-arrow)" />
            <g v-for="b in [
              { x: 20, w: 160, t: 'CI/CD', s: 'Docker · GitHub Actions' },
              { x: 220, w: 140, t: 'Бэкапы', s: 'дамп + архив журнала' },
              { x: 400, w: 114, t: 'PostgreSQL', s: 'данные · outbox' },
              { x: 526, w: 114, t: 'Redis', s: 'очереди · кэш' },
              { x: 672, w: 176, t: 'Наблюдаемость', s: 'Sentry · логи · алерты' },
              { x: 880, w: 140, t: 'Планировщик', s: 'ежедневная сверка' },
            ]" :key="b.t">
              <rect :x="b.x" y="290" :width="b.w" height="60" rx="14" class="box infra" />
              <text :x="b.x + 14" y="315" class="t">{{ b.t }}</text>
              <text :x="b.x + 14" y="334" class="s">{{ b.s }}</text>
            </g>
          </svg>
        </div>
        <div class="grid gap-x-6 gap-y-2 border-t border-line px-4 py-3.5 text-[12.5px] text-muted sm:grid-cols-3 sm:px-5">
          <span class="flex items-start gap-2"><i class="mt-1.5 h-0.5 w-5 shrink-0 rounded bg-brand" /> Исходящие: событие пишется вместе с изменением и доставляется в фоне</span>
          <span class="flex items-start gap-2"><i class="mt-1.5 h-0.5 w-5 shrink-0 rounded bg-teal" /> Входящие: сначала подпись и дубликаты, потом бизнес-действие</span>
          <span class="flex items-start gap-2"><i class="mt-1.5 h-0.5 w-5 shrink-0 rounded bg-faint" /> Пользовательский запрос не ждёт ответа внешней системы</span>
        </div>
      </div>
    </section>

    <!-- стек -->
    <section id="sec-stack" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Стек</p>
      <h2 class="mt-2 text-xl font-bold">Скучные проверенные технологии</h2>
      <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted">Критерии выбора: один разработчик должен довести продукт до запуска, а компания — легко найти второго. Поэтому массовый стек с готовыми решениями для очередей, прав и тестов.</p>
      <div class="m-rail mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" style="--rail-w: 78%">
        <div v-for="s in STACK" :key="s.title" class="card p-4">
          <div class="flex items-center justify-between gap-2">
            <span class="grid h-9 w-9 place-items-center rounded-xl bg-surface-2 text-brand-ink"><UiIcon :name="s.icon" /></span>
            <span class="badge">{{ s.tag }}</span>
          </div>
          <h3 class="mt-3 font-sans text-[15px] font-bold tracking-normal">{{ s.title }}</h3>
          <p class="mt-1.5 text-[13px] leading-relaxed text-muted">{{ s.why }}</p>
        </div>
      </div>
      <div class="mt-3 flex items-start gap-3 rounded-2xl border border-line bg-surface p-4 text-[13.5px] leading-relaxed">
        <UiIcon name="info" class="mt-0.5 text-sky" />
        <p><b>Почему не микросервисы.</b> <span class="text-muted">На старте они добавляют сетевые сбои, распределённые транзакции и отдельную инфраструктуру, не давая выигрыша при одной команде. Модули внутри монолита общаются через доменные события — если какой-то из них вырастет, его можно вынести в отдельный сервис без переписывания остальных.</span></p>
      </div>
    </section>

    <!-- модель данных -->
    <section id="sec-data" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Модель данных</p>
      <h2 class="mt-2 text-xl font-bold">Двенадцать таблиц, пять модулей</h2>
      <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted">Те же сущности, на которых работает прототип. Стрелка обозначает внешний ключ. Занятие в конкретную дату — это шаблон сетки плюс дата, отдельная таблица для него не нужна.</p>
      <div class="mt-4 grid grid-cols-1 gap-4">
        <div v-for="g in MODEL" :key="g.group" class="min-w-0">
          <div class="mb-2 flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-muted"><i class="h-2.5 w-2.5 rounded-[3px]" :style="{ background: g.color }" />{{ g.group }}</div>
          <div class="m-rail grid gap-3 sm:grid-cols-2 lg:grid-cols-3" style="--rail-w: 78%">
            <div v-for="t in g.tables" :key="t.name" class="card overflow-hidden">
              <div class="flex items-baseline justify-between gap-2 border-b border-line px-3.5 py-2.5" :style="{ background: `color-mix(in srgb, ${g.color} 9%, transparent)` }">
                <code class="font-mono text-[13px] font-bold">{{ t.name }}</code>
                <span class="truncate text-xs text-muted">{{ t.note }}</span>
              </div>
              <ul class="px-3.5 py-2.5 font-mono text-[11.5px] leading-[1.75] text-muted">
                <li v-for="f in t.fields" :key="f" class="truncate" :class="f.startsWith('→') ? 'text-ink' : ''" :title="f">{{ f }}</li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- API -->
    <section id="sec-api" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Контракт API</p>
      <h2 class="mt-2 text-xl font-bold">REST, который заменит слой src/api</h2>
      <div class="card mt-4 overflow-hidden">
        <ul class="divide-y divide-line md:hidden">
          <li v-for="e in API" :key="e.path + e.method" class="px-4 py-3">
            <div class="flex items-center gap-2"><span class="badge w-[58px] justify-center font-mono" :class="METHOD_TONE[e.method]">{{ e.method }}</span><code class="min-w-0 break-all font-mono text-xs">{{ e.path }}</code></div>
            <p class="mt-1.5 text-[13px] text-muted">{{ e.what }}</p>
          </li>
        </ul>
        <table class="table hidden md:table">
          <thead><tr><th>Метод</th><th>Путь</th><th>Назначение</th><th>Кто вызывает</th></tr></thead>
          <tbody>
            <tr v-for="e in API" :key="e.path + e.method">
              <td><span class="badge w-[58px] justify-center font-mono" :class="METHOD_TONE[e.method]">{{ e.method }}</span></td>
              <td class="whitespace-nowrap"><code class="font-mono text-[12.5px]">{{ e.path }}</code></td>
              <td class="text-muted">{{ e.what }}</td>
              <td class="whitespace-nowrap text-xs text-faint">{{ e.who }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="mt-2.5 text-xs text-faint">Версионирование через префикс /api/v1, описание в OpenAPI — из него генерируются типы для фронтенда и документация для подрядчиков.</p>
    </section>

    <!-- дорожная карта -->
    <section id="sec-roadmap" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Дорожная карта</p>
      <h2 class="mt-2 text-xl font-bold">От аудита до запуска — 12–15 недель</h2>
      <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted">Оценка для одного hands-on разработчика. Каждый этап заканчивается работающим результатом, которым студия может пользоваться, не дожидаясь следующих.</p>
      <div class="card mt-4 p-4 sm:p-5">
        <div class="mb-3 hidden grid-cols-[230px_minmax(0,1fr)] gap-4 md:grid">
          <span class="text-[11px] font-bold uppercase tracking-wider text-faint">Этап</span>
          <div class="grid" :style="{ gridTemplateColumns: `repeat(${WEEKS}, minmax(0, 1fr))` }">
            <span v-for="w in WEEKS" :key="w" class="tabular text-center text-[10.5px] text-faint">{{ w }}</span>
          </div>
        </div>
        <div class="grid gap-4 md:gap-2.5">
          <div v-for="p in PHASES" :key="p.n" class="grid gap-x-4 gap-y-1.5 md:grid-cols-[230px_minmax(0,1fr)] md:items-center">
            <div class="flex items-baseline gap-2.5">
              <span class="tabular font-display text-xs font-bold text-faint">{{ p.n }}</span>
              <div class="min-w-0">
                <div class="text-sm font-bold leading-snug">{{ p.title }}</div>
                <div class="tabular text-xs text-muted">{{ p.min === p.max ? p.min : `${p.min}–${p.max}` }} нед</div>
              </div>
            </div>
            <div>
              <div class="relative grid h-8 rounded-lg bg-surface-2" :style="{ gridTemplateColumns: `repeat(${WEEKS}, minmax(0, 1fr))` }">
                <i v-for="w in WEEKS - 1" :key="w" class="pointer-events-none absolute inset-y-0 w-px bg-line" :style="{ left: `${(w / WEEKS) * 100}%` }" />
                <span class="relative z-[1] rounded-lg" :style="{ gridColumn: `${p.start + 1} / span ${p.min}`, background: p.color }" />
                <span v-if="p.max > p.min" class="relative z-[1] rounded-r-lg" :style="{ gridColumn: `${p.start + p.min + 1} / span ${p.max - p.min}`, background: `repeating-linear-gradient(135deg, color-mix(in srgb, ${p.color} 55%, transparent) 0 5px, color-mix(in srgb, ${p.color} 18%, transparent) 5px 10px)` }" />
              </div>
              <p class="mt-1.5 text-[12.5px] leading-snug text-muted md:hidden">{{ p.result }}</p>
            </div>
          </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1.5 border-t border-line pt-3.5 text-xs text-muted">
          <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-5 rounded-[3px] bg-brand" />базовая оценка</span>
          <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-5 rounded-[3px]" style="background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--brand) 55%, transparent) 0 4px, color-mix(in srgb, var(--brand) 18%, transparent) 4px 8px)" />запас на неизвестное</span>
          <span class="tabular ml-auto hidden md:inline">шкала — недели</span>
        </div>
      </div>

      <div class="mt-3 hidden gap-3 md:grid md:grid-cols-2 lg:grid-cols-3">
        <div v-for="p in PHASES" :key="p.n" class="rounded-2xl border border-line bg-surface p-4">
          <div class="flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-[3px]" :style="{ background: p.color }" /><b class="text-[13px]">Результат этапа {{ p.n }}</b></div>
          <p class="mt-1.5 text-[13px] leading-relaxed text-muted">{{ p.result }}</p>
        </div>
      </div>

      <div class="mt-3 grid gap-3 md:grid-cols-2">
        <div class="flex items-start gap-3 rounded-2xl border border-warn/30 bg-warn/10 p-4 text-[13.5px] leading-relaxed">
          <UiIcon name="alert" class="mt-0.5 text-warn" />
          <p><b>Оценка предварительная.</b> <span class="text-muted">Она сделана по открытому сайту и тексту вакансии, без доступа к кабинетам amoCRM и Bukza и без разговора с администраторами. Этап 0 нужен, чтобы превратить её в план с точностью до недели.</span></p>
        </div>
        <div class="flex items-start gap-3 rounded-2xl border border-line bg-surface p-4 text-[13.5px] leading-relaxed">
          <UiIcon name="wallet" class="mt-0.5 text-brand-ink" />
          <p><b>Стоимость владения.</b> <span class="text-muted">На старте хватает одного сервера приложения, управляемой PostgreSQL и объектного хранилища под бэкапы — ориентировочно 6–12 тыс. ₽ в месяц; точнее после выбора хостинга. Отдельно — комиссия эквайринга по тарифу провайдера и действующие подписки на amoCRM и Bukza.</span></p>
        </div>
      </div>
    </section>

    <!-- риски -->
    <section id="sec-risks" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Риски</p>
      <h2 class="mt-2 text-xl font-bold">Что может пойти не так и что с этим делать</h2>
      <div class="card mt-4 overflow-hidden">
        <ul class="divide-y divide-line md:hidden">
          <li v-for="r in RISKS" :key="r.risk" class="px-4 py-3.5">
            <div class="flex items-start justify-between gap-3"><b class="text-sm leading-snug">{{ r.risk }}</b><span class="badge shrink-0" :class="r.level === 'высокий' ? 'badge-bad' : 'badge-warn'">{{ r.level }}</span></div>
            <p class="mt-1.5 text-[13px] text-muted">{{ r.impact }}</p>
            <p class="mt-1.5 flex gap-2 text-[13px]"><UiIcon name="shield" :size="15" class="mt-0.5 text-ok" /> {{ r.fix }}</p>
          </li>
        </ul>
        <table class="table hidden md:table">
          <thead><tr><th class="w-[24%]">Риск</th><th class="w-[26%]">Чем грозит</th><th>Как снимаем</th><th>Уровень</th></tr></thead>
          <tbody>
            <tr v-for="r in RISKS" :key="r.risk">
              <td class="align-top font-semibold">{{ r.risk }}</td>
              <td class="align-top text-muted">{{ r.impact }}</td>
              <td class="align-top">{{ r.fix }}</td>
              <td class="align-top"><span class="badge" :class="r.level === 'высокий' ? 'badge-bad' : 'badge-warn'">{{ r.level }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- безопасность -->
    <section id="sec-security" class="mt-8 scroll-mt-16 md:mt-10">
      <p class="eyebrow">Безопасность</p>
      <h2 class="mt-2 text-xl font-bold">Чек-лист до запуска</h2>
      <div class="mt-4 grid gap-x-6 gap-y-1 rounded-[20px] border border-line bg-surface p-4 sm:p-5 md:grid-cols-2">
        <div v-for="s in SECURITY" :key="s.title" class="flex items-start gap-3 py-2.5">
          <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-md bg-ok/15 text-ok"><UiIcon name="check" :size="13" :stroke="3" /></span>
          <div><div class="text-sm font-semibold">{{ s.title }}</div><div class="mt-0.5 text-[13px] leading-relaxed text-muted">{{ s.text }}</div></div>
        </div>
      </div>
    </section>

    <section class="mt-10 flex flex-col items-start gap-4 rounded-[20px] border border-line p-5 sm:flex-row sm:items-center sm:p-6" style="background: linear-gradient(120deg, color-mix(in srgb, var(--brand) 14%, var(--surface)), var(--surface) 60%)">
      <div class="min-w-0 flex-1">
        <h2 class="text-lg font-bold">Посмотрите, как это работает вживую</h2>
        <p class="mt-1.5 text-sm text-muted">Журнал доставок, повторы и дедупликация — в разделе «Интеграции». Единый календарь без двойных броней — в «Залах и аренде».</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <RouterLink :to="{ name: 'admin-integrations' }" class="btn btn-primary">Интеграции <UiIcon name="arrow-right" :size="16" /></RouterLink>
        <RouterLink :to="{ name: 'admin-halls' }" class="btn btn-soft">Залы и аренда</RouterLink>
      </div>
    </section>
  </div>
</template>

<style scoped>
.arch text { font-family: var(--font-sans); }
.arch .cap { fill: var(--faint); font-size: 10.5px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; }
.arch .t { fill: var(--text); font-size: 13.5px; font-weight: 700; }
.arch .s { fill: var(--muted); font-size: 11px; }
.arch .p { fill: var(--text); font-size: 11.5px; font-weight: 600; }
.arch .box { fill: var(--surface-2); stroke: var(--line-strong); stroke-width: 1; }
.arch .core { fill: color-mix(in srgb, var(--brand) 7%, var(--surface-2)); stroke: color-mix(in srgb, var(--brand) 45%, transparent); }
.arch .pill { fill: var(--surface); stroke: var(--line); }
.arch .hotbox { stroke: color-mix(in srgb, var(--brand) 55%, transparent); }
.arch .coolbox { stroke: color-mix(in srgb, var(--teal) 60%, transparent); }
.arch .infra { fill: transparent; stroke-dasharray: 4 4; }
.arch .line { fill: none; stroke: var(--faint); stroke-width: 1.5; }
.arch .line.hot { stroke: var(--brand); }
.arch .line.cool { stroke: var(--teal); }
.arch .head { fill: var(--faint); }
.arch .head-hot { fill: var(--brand); }
.arch .head-cool { fill: var(--teal); }
</style>
