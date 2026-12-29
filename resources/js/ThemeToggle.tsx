import type { Theme } from './theme'

export default function ThemeToggle({ theme, onToggle, className }: { theme: Theme; onToggle: () => void; className?: string }) {
  return (
    <button
      type="button"
      className={className || 'w-full rounded-md border border-line px-3 py-2 text-left text-sm text-mute hover:bg-raise hover:text-foreground'}
      aria-label={'Beralih ke tema ' + (theme === 'dark' ? 'terang' : 'gelap')}
      title={'Beralih ke tema ' + (theme === 'dark' ? 'terang' : 'gelap')}
      onClick={onToggle}
    >
      Tema {theme === 'dark' ? 'terang' : 'gelap'}
    </button>
  )
}
