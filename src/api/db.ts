// «Бэкенд в браузере». Единое реактивное хранилище + сохранение в localStorage.
// Сторы работают с ним как с репозиториями; при появлении настоящего API меняется только этот слой:
// вместо мутаций `db` — вызовы REST (см. контракт в /admin/architecture).
import { reactive, watch } from 'vue'
import type { DB } from '@/domain/types'
import { buildSeed, DB_VERSION } from './seed'

const KEY = 'ipanema-mvp-db'

function load(): DB {
  try {
    const raw = localStorage.getItem(KEY)
    if (raw) {
      const parsed = JSON.parse(raw) as DB
      // демо-данные привязаны к дате генерации: если сид устарел больше чем на день — пересобираем
      const fresh = Date.now() - new Date(parsed.seededAt).getTime() < 36 * 3600_000
      if (parsed.version === DB_VERSION && fresh) return parsed
    }
  } catch {
    /* приватный режим или повреждённые данные — просто начинаем с чистого сида */
  }
  return buildSeed()
}

export const db = reactive<DB>(load())

let timer: ReturnType<typeof setTimeout> | undefined
function persist() {
  clearTimeout(timer)
  timer = setTimeout(() => {
    try {
      localStorage.setItem(KEY, JSON.stringify(db))
    } catch {
      /* хранилище недоступно — демо продолжает работать в памяти */
    }
  }, 400)
}
watch(db, persist, { deep: true })

export function resetDb() {
  Object.assign(db, buildSeed())
}

/** Имитация сетевой задержки для mock-запросов */
export function latency(min = 350, max = 900): Promise<void> {
  return new Promise((r) => setTimeout(r, min + Math.random() * (max - min)))
}
