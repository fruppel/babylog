/** 754 → "00:12:34", as the timer shows it. */
export function clock(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds))
  const hh = String(Math.floor(s / 3600)).padStart(2, '0')
  const mm = String(Math.floor((s % 3600) / 60)).padStart(2, '0')
  const ss = String(s % 60).padStart(2, '0')
  return `${hh}:${mm}:${ss}`
}

/** 754 → "12 Min.", 4000 → "1 Std. 6 Min." */
export function minutes(seconds: number): string {
  const total = Math.round(seconds / 60)
  if (total === 0) return seconds > 0 ? '< 1 Min.' : '0 Min.'
  if (total < 60) return `${total} Min.`
  const h = Math.floor(total / 60)
  const m = total % 60
  return m === 0 ? `${h} Std.` : `${h} Std. ${m} Min.`
}

const timeFormat = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit' })
const dateFormat = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: 'numeric', month: 'short' })
const longDateFormat = new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'long', year: 'numeric' })

export function time(iso: string): string {
  return timeFormat.format(new Date(iso))
}

function startOfDay(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate())
}

/** "Heute", "Gestern" or "Mo., 8. Dez." */
export function day(iso: string): string {
  const days = Math.round((startOfDay(new Date()).getTime() - startOfDay(new Date(iso)).getTime()) / 86400000)
  if (days === 0) return 'Heute'
  if (days === 1) return 'Gestern'
  return dateFormat.format(new Date(iso))
}

/** "Heute, 20:11" — the list's first column. */
export function dayTime(iso: string): string {
  return `${day(iso)}, ${time(iso)}`
}

export function longDate(isoDate: string): string {
  return longDateFormat.format(new Date(`${isoDate}T12:00:00`))
}

/** "vor 2 Std. 5 Min." */
export function ago(iso: string, now = Date.now()): string {
  const seconds = Math.max(0, (now - new Date(iso).getTime()) / 1000)
  if (seconds < 60) return 'gerade eben'
  return `vor ${minutes(seconds)}`
}

/** Local midnight today, for "today" counts — only the browser knows its time zone. */
export function todayStartIso(): string {
  return startOfDay(new Date()).toISOString()
}

/** "3 Wochen, 2 Tage" / "4 Monate, 1 Woche" — the age line under the baby's name. */
export function age(birthDate: string, now = new Date()): string {
  const born = new Date(`${birthDate}T00:00:00`)
  const days = Math.floor((startOfDay(now).getTime() - born.getTime()) / 86400000)
  if (days < 0) return ''
  if (days === 0) return 'heute geboren'
  if (days < 14) return days === 1 ? '1 Tag' : `${days} Tage`
  const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`
  if (days < 7 * 13) {
    const weeks = Math.floor(days / 7)
    const rest = days % 7
    return rest ? `${plural(weeks, 'Woche', 'Wochen')}, ${plural(rest, 'Tag', 'Tage')}` : plural(weeks, 'Woche', 'Wochen')
  }
  let months = (now.getFullYear() - born.getFullYear()) * 12 + now.getMonth() - born.getMonth()
  if (now.getDate() < born.getDate()) months--
  if (months < 24) {
    const anchor = new Date(born.getFullYear(), born.getMonth() + months, born.getDate())
    const weeks = Math.floor((startOfDay(now).getTime() - anchor.getTime()) / (7 * 86400000))
    return weeks ? `${plural(months, 'Monat', 'Monate')}, ${plural(weeks, 'Woche', 'Wochen')}` : plural(months, 'Monat', 'Monate')
  }
  return plural(Math.floor(months / 12), 'Jahr', 'Jahre')
}

/** 4120 → "4.120 g" */
export function grams(value: number): string {
  return `${value.toLocaleString('de-DE')} g`
}

/** 1120 → "1.120 ml" */
export function millilitres(value: number): string {
  return `${value.toLocaleString('de-DE')} ml`
}

/** 4120 → "4,12 kg" */
export function kilograms(value: number): string {
  return `${(value / 1000).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 3 })} kg`
}

/** A Date as the value of <input type="datetime-local">, in local time. */
export function toLocalInput(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

/** The value of <input type="datetime-local"> as an instant the API takes. */
export function fromLocalInput(value: string): string {
  return new Date(value).toISOString()
}

export function todayDate(): string {
  return toLocalInput(new Date()).slice(0, 10)
}
