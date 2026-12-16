export type ThemeChoice = 'auto' | 'light' | 'dark'

const KEY = 'babylog_theme'
const media = window.matchMedia('(prefers-color-scheme: dark)')

/** Per device, like the selected baby: one parent's phone may be dark while the other's is not. */
export function themeChoice(): ThemeChoice {
  const stored = localStorage.getItem(KEY)
  return stored === 'light' || stored === 'dark' ? stored : 'auto'
}

export function setThemeChoice(choice: ThemeChoice): void {
  if (choice === 'auto') localStorage.removeItem(KEY)
  else localStorage.setItem(KEY, choice)
  applyTheme()
}

function applyTheme(): void {
  const choice = themeChoice()
  const dark = choice === 'dark' || (choice === 'auto' && media.matches)
  document.documentElement.classList.toggle('dark', dark)
  // The browser's own bars (status bar, address bar) follow the page.
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#0c1512' : '#f3faf6')
}

/** "Automatisch" follows the system, which on most phones turns dark at night. */
export function initTheme(): void {
  applyTheme()
  media.addEventListener('change', applyTheme)
}
