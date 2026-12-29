export default {
  content: ['./resources/views/**/*.blade.php', './resources/js/**/*.{ts,tsx}'],
  theme: {
    extend: {
      colors: {
        ink: 'rgb(var(--color-ink) / <alpha-value>)',
        panel: 'rgb(var(--color-panel) / <alpha-value>)',
        raise: 'rgb(var(--color-raise) / <alpha-value>)',
        line: 'rgb(var(--color-line) / <alpha-value>)',
        mute: 'rgb(var(--color-mute) / <alpha-value>)',
        brass: 'rgb(var(--color-brass) / <alpha-value>)',
        ok: 'rgb(var(--color-ok) / <alpha-value>)',
        warn: 'rgb(var(--color-warn) / <alpha-value>)',
        bad: 'rgb(var(--color-bad) / <alpha-value>)',
        foreground: 'rgb(var(--color-foreground) / <alpha-value>)',
        'on-brass': 'rgb(var(--color-on-brass) / <alpha-value>)',
      },
      fontFamily: { sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'], serif: ['Fraunces', 'Georgia', 'serif'] },
    },
  },
  plugins: [],
}
