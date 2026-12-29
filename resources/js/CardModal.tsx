import { useEffect, useState } from 'react'
import { api } from './api'
import CardLabelEditor from './CardLabel'
import { BRIEF_OPTS, DOT, GROUPS, timeAgo, INP, LABEL, missing, parseBooking, statusOf, titleOf } from './fields'

export default function CardModal({ card, onClose, onSaved, onRefresh }: any) {
  const [title, setTitle] = useState(card.title)
  const [d, setD] = useState<any>(card.data || {})
  const [paste, setPaste] = useState('')
  const labels = card.labels || []
  const [showLog, setShowLog] = useState(false)
  const [activity, setActivity] = useState<any[]>([])
  const [actLoading, setActLoading] = useState(false)
  const loadLog = async () => {
    if (showLog) return setShowLog(false)
    setActLoading(true)
    try { setActivity(await api('/cards/' + card.id + '/activity')); setShowLog(true) } catch {}
    setActLoading(false)
  }
  useEffect(() => {
    const k = (e: KeyboardEvent) => e.key === 'Escape' && onClose()
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  }, [])
  const set = (k: string, v: string) => setD((p: any) => ({ ...p, [k]: v }))
  const brief: string[] = Array.isArray(d.brief) ? d.brief : []
  const checked = (k: string) => (k === 'cetak_sendiri' ? d.cetak === 'Ya' : brief.includes(k))
  const toggle = (k: string) => {
    if (k === 'cetak_sendiri') return set('cetak', d.cetak === 'Ya' ? 'Tidak' : 'Ya')
    setD((p: any) => {
      const cur: string[] = Array.isArray(p.brief) ? p.brief : []
      return { ...p, brief: cur.includes(k) ? cur.filter(x => x !== k) : [...cur, k] }
    })
  }

  const fill = (text: string) => {
    setPaste(text)
    const p = parseBooking(text)
    setD((x: any) => ({ ...x, ...p }))
    if (titleOf(p)) setTitle(titleOf(p))
  }
  const save = async () => {
    await api('/cards/' + card.id, 'PATCH', { title: title.trim() || 'Booking baru', data: d })
    onSaved()
  }
  const del = async () => {
    if (confirm('Pindahkan kartu ini ke Arsip? Kartu akan terhapus permanen otomatis setelah 30 hari.')) {
      await api('/cards/' + card.id, 'DELETE')
      onSaved()
    }
  }

  const m = missing(d)
  const st = statusOf(d)
  const cls = (k: string) => INP + (m.main.includes(k) ? ' ring-1 ring-bad/60' : m.other.includes(k) ? ' ring-1 ring-warn/50' : '')

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/70 p-4" onMouseDown={e => e.target === e.currentTarget && onClose()}>
      <div className="my-6 w-full max-w-2xl rounded-xl border border-line bg-panel">
        <div className="flex items-center gap-3 border-b border-line p-4">
          <span className={'h-3 w-3 shrink-0 rounded-full ' + DOT[st]} />
          <input className="min-w-0 flex-1 bg-transparent font-serif text-xl font-semibold outline-none" value={title} onChange={e => setTitle(e.target.value)} />
          <span className="text-xs text-mute">{LABEL[st]}</span>
        </div>
        <div className="space-y-5 p-4">
          <div>
            <span className="mb-2 block text-xs text-mute">Catatan tambahan</span>
            <CardLabelEditor cardId={card.id} labels={labels} onChange={onRefresh} />
          </div>
          <div>
            <span className="mb-2 block text-xs text-mute">Catatan khusus</span>
            <div className="grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2">
              {BRIEF_OPTS.map(([k, label]) => (
                <label key={k} className="flex cursor-pointer items-center gap-2 text-sm">
                  <input type="checkbox" className="accent-brass" checked={checked(k)} onChange={() => toggle(k)} />
                  {label}
                </label>
              ))}
            </div>
            <label className="mt-3 block">
              <span className="mb-1 block text-xs text-mute">Catatan khusus tambahan</span>
              <textarea rows={3} className={INP} placeholder="Tulis catatan khusus..." value={d.catatan_khusus || ''} onChange={e => set('catatan_khusus', e.target.value)} />
            </label>
          </div>
          <label className="block">
            <span className="mb-1 block text-xs text-mute">Tempel teks form booking, kolom terisi otomatis</span>
            <textarea rows={3} className={INP} value={paste} onChange={e => fill(e.target.value)} />
          </label>
          {GROUPS.map(g => (
            <section key={g.title}>
              <h4 className="mb-2 text-sm font-semibold text-brass">{g.title}</h4>
              <div className="grid grid-cols-2 gap-3">
                {g.fields.map(([k, label]) => (
                  <label key={k} className={['alamat', 'catatan', 'urutan'].includes(k) ? 'col-span-2' : ''}>
                    <span className="mb-1 block text-xs text-mute">{label}</span>
                    {k === 'cetak' ? (
                      <select className={cls(k)} value={d[k] || ''} onChange={e => set(k, e.target.value)}>
                        <option value="">Pilih</option>
                        <option>Ya</option>
                        <option>Tidak</option>
                      </select>
                    ) : k === 'alamat' || k === 'catatan' ? (
                      <textarea rows={2} className={cls(k)} value={d[k] || ''} onChange={e => set(k, e.target.value)} />
                    ) : (
                      <input className={cls(k)} type={k === 'tanggal' ? 'date' : 'text'} list={k === 'paket' ? 'paket' : undefined} value={d[k] || ''} onChange={e => set(k, e.target.value)} />
                    )}
                  </label>
                ))}
              </div>
            </section>
          ))}
        </div>
        <div className="border-t border-line">
            <button className="w-full px-4 py-2 text-left text-xs text-mute hover:text-foreground" onClick={loadLog}>
              {actLoading ? 'Memuat...' : showLog ? '▲ Sembunyikan log aktivitas' : '▼ Log aktivitas'}
            </button>
            {showLog && (
              <div className="max-h-52 overflow-auto bg-ink px-4 pb-3">
                {activity.length === 0 ? <p className="text-xs text-mute">Belum ada aktivitas.</p>
                  : activity.map((a: any, i: number) => (
                    <div key={i} className="flex items-start gap-2 border-b border-line/40 py-1.5 last:border-0 text-xs">
                      <span className="min-w-0 flex-1"><span className="font-medium">{a.actor}</span> <span className="text-mute">{a.act}</span></span>
                      <span className="shrink-0 whitespace-nowrap text-mute">{timeAgo(a.created_at)}</span>
                    </div>
                  ))}
              </div>
            )}
          </div>
          <div className="flex items-center gap-3 border-t border-line p-4">
            <button className="text-sm text-mute hover:text-bad" onClick={del}>Hapus kartu</button>
          <button className="ml-auto text-sm text-mute hover:text-foreground" onClick={onClose}>Batal</button>
          <button className="rounded-md bg-brass px-4 py-1.5 text-sm font-semibold text-on-brass" onClick={save}>Simpan</button>
          </div>
      </div>
      <datalist id="paket">
        <option value="Bronze" />
        <option value="Silver" />
        <option value="Gold" />
      </datalist>
    </div>
  )
}
