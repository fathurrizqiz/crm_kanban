import { useEffect, useState } from 'react'
import { api } from './api'
import { COLORS, LabelStrip } from './CardLabel'
import { BRIEF_OPTS, DOT, GROUPS, LABEL, briefChips, fmtDate, hDay, statusOf, timeAgo } from './fields'

const fmtDateTime = (iso?: string) => {
  if (!iso) return '-'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

function countdownInfo(expiresAt: string, nowMs: number) {
  const ms = Math.max(0, new Date(expiresAt).getTime() - nowMs)
  const totalSecs = Math.floor(ms / 1000)
  const days = Math.floor(totalSecs / 86400)
  const hours = Math.floor((totalSecs % 86400) / 3600)
  const mins = Math.floor((totalSecs % 3600) / 60)
  const secs = totalSecs % 60
  const pad = (n: number) => String(n).padStart(2, '0')
  const label = ms <= 0
    ? 'Segera dihapus permanen'
    : days > 0
      ? `${days} hari ${hours} jam ${pad(mins)} mnt ${pad(secs)} dtk lagi`
      : `${hours} jam ${pad(mins)} mnt ${pad(secs)} dtk lagi`
  const shortLabel = ms <= 0 ? 'Kedaluwarsa' : days > 0 ? `${days} hari lagi` : `${hours} jam ${pad(mins)} mnt lagi`
  const cls = ms <= 0 || days <= 3
    ? 'border-bad/40 bg-bad/15 text-bad'
    : days <= 7
      ? 'border-warn/40 bg-warn/15 text-warn'
      : 'border-brass/40 bg-brass/15 text-brass'
  return { ms, days, label, shortLabel, cls }
}

function ArchivedCardModal({ card, onClose }: { card: any; onClose: () => void }) {
  const d = card.data || {}
  const st = statusOf(d)
  const labels = card.labels || []
  const brief: string[] = Array.isArray(d.brief) ? d.brief : []
  const checkedBrief = BRIEF_OPTS.filter(([k]) => (k === 'cetak_sendiri' ? d.cetak === 'Ya' : brief.includes(k)))
  const [showLog, setShowLog] = useState(false)
  const [activity, setActivity] = useState<any[]>([])
  const [actLoading, setActLoading] = useState(false)

  useEffect(() => {
    const k = (e: KeyboardEvent) => e.key === 'Escape' && onClose()
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  }, [onClose])

  const loadLog = async () => {
    if (showLog) return setShowLog(false)
    setActLoading(true)
    try {
      setActivity(await api('/cards/' + card.id + '/activity'))
      setShowLog(true)
    } catch {}
    setActLoading(false)
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/70 p-4" onMouseDown={e => e.target === e.currentTarget && onClose()}>
      <div className="my-6 w-full max-w-2xl rounded-xl border border-line bg-panel">
        <div className="flex items-center gap-3 border-b border-line p-4">
          <span className={'h-3 w-3 shrink-0 rounded-full ' + DOT[st]} />
          <h3 className="min-w-0 flex-1 font-serif text-xl font-semibold">{card.title}</h3>
          <span className="rounded border border-line px-2 py-0.5 text-xs text-mute">Arsip (baca saja)</span>
          <span className="text-xs text-mute">{LABEL[st]}</span>
        </div>

        {(card.board_title || card.list_title || card.deleted_at) && (
          <div className="flex flex-wrap gap-x-4 gap-y-1 border-b border-line/60 bg-ink/50 px-4 py-2 text-xs text-mute">
            {card.board_title && <span>Board: <span className="text-white/90">{card.board_title}</span></span>}
            {card.list_title && <span>List: <span className="text-white/90">{card.list_title}</span></span>}
            {card.deleted_at && <span>Dihapus: <span className="text-white/90">{fmtDateTime(card.deleted_at)}</span></span>}
          </div>
        )}

        <div className="space-y-5 p-4">
          {labels.length > 0 && (
            <div>
              <span className="mb-2 block text-xs text-mute">Catatan tambahan</span>
              <div className="space-y-2">
                {labels.map((l: any) => (
                  <div key={l.id} className="flex gap-2 rounded-lg border border-line bg-ink p-2.5">
                    <span className={'mt-0.5 h-5 w-1.5 shrink-0 rounded-full ' + (COLORS[l.color] || COLORS.biru)} />
                    <div className="min-w-0 flex-1">
                      {l.title && <div className="text-sm font-medium">{l.title}</div>}
                      {l.isi && <div className="mt-0.5 whitespace-pre-wrap break-words text-xs text-mute">{l.isi}</div>}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {(checkedBrief.length > 0 || d.catatan_khusus) && (
            <div>
              <span className="mb-2 block text-xs text-mute">Catatan khusus</span>
              {checkedBrief.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                  {checkedBrief.map(([k, lbl]) => (
                    <span key={k} className="rounded border border-brass/40 bg-brass/10 px-2 py-0.5 text-xs font-medium text-brass">{lbl}</span>
                  ))}
                </div>
              )}
              {d.catatan_khusus && <p className="mt-2 whitespace-pre-wrap text-sm text-white/90">{d.catatan_khusus}</p>}
            </div>
          )}

          {GROUPS.map(g => (
            <section key={g.title}>
              <h4 className="mb-2 text-sm font-semibold text-brass">{g.title}</h4>
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                {g.fields.map(([k, lbl]) => {
                  const val = k === 'tanggal' ? fmtDate(d[k]) : d[k]
                  return (
                    <div key={k} className={['alamat', 'catatan', 'urutan'].includes(k) ? 'sm:col-span-2' : ''}>
                      <div className="mb-1 text-xs text-mute">{lbl}</div>
                      <div className="min-h-[34px] whitespace-pre-wrap break-words rounded-md border border-line bg-ink px-2.5 py-1.5 text-sm">
                        {val ? String(val) : <span className="text-mute">-</span>}
                      </div>
                    </div>
                  )
                })}
              </div>
            </section>
          ))}
        </div>

        <div className="border-t border-line">
          <button className="w-full px-4 py-2 text-left text-xs text-mute hover:text-white" onClick={loadLog}>
            {actLoading ? 'Memuat...' : showLog ? '▲ Sembunyikan log aktivitas' : '▼ Log aktivitas'}
          </button>
          {showLog && (
            <div className="max-h-52 overflow-auto bg-ink px-4 pb-3">
              {activity.length === 0 ? (
                <p className="text-xs text-mute">Belum ada aktivitas.</p>
              ) : (
                activity.map((a: any, i: number) => (
                  <div key={i} className="flex items-start gap-2 border-b border-line/40 py-1.5 text-xs last:border-0">
                    <span className="min-w-0 flex-1"><span className="font-medium">{a.actor}</span> <span className="text-mute">{a.act}</span></span>
                    <span className="shrink-0 whitespace-nowrap text-mute">{timeAgo(a.created_at)}</span>
                  </div>
                ))
              )}
            </div>
          )}
        </div>

        <div className="flex items-center justify-end border-t border-line p-4">
          <button className="rounded-md bg-brass px-4 py-1.5 text-sm font-semibold text-ink" onClick={onClose}>Tutup</button>
        </div>
      </div>
    </div>
  )
}

export default function Archive({ tick }: { tick?: number }) {
  const [lists, setLists] = useState<any[]>([])
  const [cards, setCards] = useState<any[]>([])
  const [tab, setTab] = useState<'all' | 'card' | 'list'>('all')
  const [loading, setLoading] = useState(true)
  const [selected, setSelected] = useState<any>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [openCard, setOpenCard] = useState<any>(null)
  const [offsetMs, setOffsetMs] = useState(0)
  const [nowMs, setNowMs] = useState(() => Date.now())
  const [q, setQ] = useState('')
  const [restoring, setRestoring] = useState<string | null>(null)

  const syncClock = (serverNow?: string) => {
    if (!serverNow) return
    const srv = new Date(serverNow).getTime()
    if (!Number.isNaN(srv)) setOffsetMs(srv - Date.now())
  }

  const loadArchive = async () => {
    setLoading(true)
    try {
      const res = await api('/archive')
      syncClock(res.now)
      setLists(res.lists || [])
      setCards(res.cards || [])
    } finally {
      setLoading(false)
    }
  }

  const restore = async (kind: 'card' | 'list', id: number) => {
    const key = kind + '-' + id
    setRestoring(key)
    try {
      await api('/' + kind + 's/' + id + '/restore', 'PATCH')
      if (kind === 'list' && selected?.id === id) {
        setSelected(null)
        setOpenCard(null)
      }
      await loadArchive()
    } finally {
      setRestoring(null)
    }
  }

  const openListDetail = async (id: number) => {
    setDetailLoading(true)
    try {
      const res = await api('/archive/' + id)
      syncClock(res.now)
      setSelected(res.list)
    } finally {
      setDetailLoading(false)
    }
  }

  useEffect(() => { loadArchive() }, [tick])

  useEffect(() => {
    const t = setInterval(() => setNowMs(Date.now() + offsetMs), 1000)
    return () => clearInterval(t)
  }, [offsetMs])

  const currentNow = nowMs

  if (selected) {
    const cd = countdownInfo(selected.expires_at, currentNow)
    return (
      <div className="mx-auto max-w-5xl space-y-5 p-6">
        <div className="flex flex-wrap items-center gap-3 border-b border-line pb-4">
          <button
            className="rounded-md border border-line bg-panel px-3 py-1.5 text-sm text-mute hover:border-brass hover:text-white"
            onClick={() => { setSelected(null); setOpenCard(null); loadArchive() }}
          >
            ← Kembali ke Arsip
          </button>
          <div className="min-w-0 flex-1">
            <div className="text-xs text-mute">Board: {selected.board_title || '-'}</div>
            <h2 className="truncate font-serif text-2xl font-semibold">{selected.title}</h2>
          </div>
          <button
            className="rounded-md border border-ok/40 bg-ok/10 px-3 py-1.5 text-sm font-medium text-ok hover:bg-ok/20 disabled:opacity-50"
            disabled={restoring === 'list-' + selected.id}
            onClick={() => restore('list', selected.id)}
          >
            {restoring === 'list-' + selected.id ? 'Memulihkan...' : 'Pulihkan list'}
          </button>
          <span className={'rounded-md border px-2.5 py-1 text-xs font-medium ' + cd.cls}>
            Hapus otomatis: {cd.label}
          </span>
        </div>

        <div className="grid gap-3 rounded-xl border border-line bg-panel p-4 text-sm sm:grid-cols-3">
          <div>
            <div className="text-xs text-mute">Tanggal dihapus</div>
            <div className="mt-0.5 font-medium">{fmtDateTime(selected.deleted_at)}</div>
          </div>
          <div>
            <div className="text-xs text-mute">Jadwal hapus permanen</div>
            <div className="mt-0.5 font-medium">{fmtDateTime(selected.expires_at)}</div>
          </div>
          <div>
            <div className="text-xs text-mute">Jumlah kartu</div>
            <div className="mt-0.5 font-medium">{selected.cards.length} kartu</div>
          </div>
        </div>

        {selected.cards.length === 0 ? (
          <div className="rounded-xl border border-dashed border-line p-8 text-center text-sm text-mute">
            List ini tidak memiliki kartu saat dihapus.
          </div>
        ) : (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {selected.cards.map((c: any) => {
              const d = c.data || {}
              const st = statusOf(d)
              const h = hDay(d.tanggal)
              return (
                <div
                  key={c.id}
                  onClick={() => setOpenCard(c)}
                  className="cursor-pointer rounded-xl border border-line bg-panel p-3 text-sm transition hover:border-brass/60"
                >
                  <LabelStrip labels={c.labels || []} />
                  <div className="flex items-start gap-2">
                    <span className={'mt-1.5 h-2 w-2 shrink-0 rounded-full ' + DOT[st]} />
                    <div className="min-w-0 flex-1 leading-snug">
                      <span className="font-medium">{c.title}</span>
                      {briefChips(d).map(ch => (
                        <span key={ch} className="ml-1.5 inline-block rounded border border-brass/40 px-1.5 py-px align-middle text-[10px] font-medium leading-4 text-brass">{ch}</span>
                      ))}
                    </div>
                  </div>
                  {(d.tanggal || h !== null || c.last_actor) && (
                    <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-0.5 pl-4 text-xs text-mute">
                      {d.tanggal && <span>{fmtDate(d.tanggal)}</span>}
                      {h !== null && <span className="font-medium text-brass">H-{h}</span>}
                      {c.last_actor && <span className="max-w-[220px] truncate">{c.last_actor} {c.last_act} · {timeAgo(c.updated_at)}</span>}
                    </div>
                  )}
                </div>
              )
            })}
          </div>
        )}

        {openCard && <ArchivedCardModal card={openCard} onClose={() => setOpenCard(null)} />}
      </div>
    )
  }

  const combined = [
    ...lists.map(l => ({ kind: 'list' as const, item: l })),
    ...cards.map(c => ({ kind: 'card' as const, item: c })),
  ].sort((a, b) => new Date(b.item.deleted_at).getTime() - new Date(a.item.deleted_at).getTime())

  const filtered = combined.filter(({ kind, item }) => {
    if (tab !== 'all' && kind !== tab) return false
    if (!q.trim()) return true
    const d = item.data || {}
    const hay = [item.title, item.board_title, item.list_title, d.pria, d.wanita, d.catatan, d.catatan_khusus, d.hp, d.email].filter(Boolean).join(' ').toLowerCase()
    return hay.includes(q.trim().toLowerCase())
  })

  const tabBtn = (on: boolean) => 'rounded-md px-3 py-1.5 text-xs font-medium ' + (on ? 'bg-brass text-ink' : 'border border-line bg-panel text-mute hover:text-white')

  return (
    <div className="mx-auto max-w-5xl space-y-5 p-6">
      <div className="flex flex-wrap items-center gap-3">
        <div className="mr-auto">
          <h2 className="font-serif text-2xl font-semibold">Arsip</h2>
          <p className="text-sm text-mute">List dan kartu yang dihapus disimpan 30 hari sebelum dihapus permanen otomatis oleh sistem.</p>
        </div>
        {combined.length > 0 && (
          <input
            className="w-64 rounded-md border border-line bg-ink px-2.5 py-1.5 text-sm outline-none focus:border-brass"
            placeholder="Cari list, kartu, atau board..."
            value={q}
            onChange={e => setQ(e.target.value)}
          />
        )}
      </div>

      {combined.length > 0 && (
        <div className="flex flex-wrap gap-2">
          <button className={tabBtn(tab === 'all')} onClick={() => setTab('all')}>Semua ({combined.length})</button>
          <button className={tabBtn(tab === 'card')} onClick={() => setTab('card')}>Kartu ({cards.length})</button>
          <button className={tabBtn(tab === 'list')} onClick={() => setTab('list')}>List ({lists.length})</button>
        </div>
      )}

      {loading || detailLoading ? (
        <p className="py-8 text-sm text-mute">Memuat arsip...</p>
      ) : filtered.length === 0 ? (
        <div className="rounded-xl border border-dashed border-line p-10 text-center text-sm text-mute">
          {combined.length === 0 ? 'Belum ada list atau kartu di dalam arsip.' : 'Tidak ada arsip yang cocok.'}
        </div>
      ) : (
        <div className="space-y-3">
          {filtered.map(({ kind, item }) => {
            const cd = countdownInfo(item.expires_at, currentNow)
            const isList = kind === 'list'
            return (
              <div
                key={kind + '-' + item.id}
                onClick={() => isList ? openListDetail(item.id) : setOpenCard(item)}
                className="flex cursor-pointer flex-wrap items-center gap-4 rounded-xl border border-line bg-panel p-4 transition hover:border-brass/60"
              >
                <div className="min-w-0 flex-1 space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className={'rounded border px-2 py-0.5 text-xs font-medium ' + cd.cls} title={'Dihapus otomatis pada ' + fmtDateTime(item.expires_at)}>
                      {cd.shortLabel}
                    </span>
                    <span className="rounded border border-line bg-raise px-2 py-0.5 text-[11px] font-medium text-mute">
                      {isList ? 'List' : 'Kartu'}
                    </span>
                    <h3 className="truncate font-serif text-lg font-semibold">{item.title}</h3>
                  </div>
                  <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-mute">
                    <span>Board: <span className="text-white/90">{item.board_title || '-'}</span></span>
                    {!isList && <span>List: <span className="text-white/90">{item.list_title || '-'}</span></span>}
                    {isList && <span>{item.card_count} kartu</span>}
                    <span>Dihapus: <span className="text-white/90">{fmtDateTime(item.deleted_at)}</span></span>
                    <span>Hitung mundur: <span className="text-white/90">{cd.label}</span></span>
                  </div>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                  <span className="rounded-md border border-line bg-raise px-3 py-1.5 text-xs font-medium text-white">
                    Lihat detail →
                  </span>
                  <button
                    className="rounded-md border border-ok/40 bg-ok/10 px-3 py-1.5 text-xs font-medium text-ok hover:bg-ok/20 disabled:opacity-50"
                    disabled={restoring === (isList ? 'list-' : 'card-') + item.id}
                    onClick={e => {
                      e.stopPropagation()
                      restore(isList ? 'list' : 'card', item.id)
                    }}
                  >
                    {restoring === (isList ? 'list-' : 'card-') + item.id ? 'Memulihkan...' : 'Pulihkan'}
                  </button>
                </div>
              </div>
            )
          })}
        </div>
      )}

      {openCard && <ArchivedCardModal card={openCard} onClose={() => setOpenCard(null)} />}
    </div>
  )
}
