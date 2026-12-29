import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { DndContext, DragEndEvent, DragMoveEvent, DragOverlay, PointerSensor, pointerWithin, useDraggable, useDroppable, useSensor, useSensors } from '@dnd-kit/core'
import { api } from './api'
import CardModal from './CardModal'
import { DOT, INP, briefChips, MONTHS, fmtDate, followDays, hDay, parseBooking, statusOf, timeAgo, titleOf } from './fields'
import { LabelStrip } from './CardLabel'

const qsa = (sel: string, root: ParentNode = document) => Array.from(root.querySelectorAll<HTMLElement>(sel))
type CardPosition = { left: number; top: number }
const captureCardPositions = () => {
  const positions = new Map<number, CardPosition>()
  qsa('[data-card]').forEach(card => {
    const { left, top } = card.getBoundingClientRect()
    positions.set(Number(card.dataset.card), { left, top })
  })
  return positions
}
const dropTargetListId = (event: DragMoveEvent | DragEndEvent): number | null => {
  const overId = event.over ? String(event.over.id) : ''
  if (overId.startsWith('drop-list-')) return Number(overId.slice(10))
  const pointer = event.activatorEvent as PointerEvent
  const target = document.elementFromPoint(
    (pointer.clientX ?? 0) + event.delta.x,
    (pointer.clientY ?? 0) + event.delta.y,
  )
  const list = target?.closest<HTMLElement>('[data-list]')
  return list ? Number(list.dataset.list) : null
}
const dropTargetCardId = (event: DragMoveEvent | DragEndEvent): number | null => {
  const overId = event.over ? String(event.over.id) : ''
  if (overId.startsWith('drop-card-')) return Number(overId.slice(10))
  const pointer = event.activatorEvent as PointerEvent
  const target = document.elementFromPoint(
    (pointer.clientX ?? 0) + event.delta.x,
    (pointer.clientY ?? 0) + event.delta.y,
  )
  const card = target?.closest<HTMLElement>('[data-card]')
  return card ? Number(card.dataset.card) : null
}
const AUTO_REFRESH_STORAGE_KEY = 'board-auto-refresh-seconds'
const DATE_SORT_STORAGE_PREFIX = 'board-list-date-sort-'
const DATE_FILTER_STORAGE_PREFIX = 'board-list-date-filter-'
const AUTO_REFRESH_OPTIONS = [
  { seconds: 0, label: 'Mati' },
  { seconds: 5, label: '5 detik' },
  { seconds: 15, label: '15 detik' },
  { seconds: 30, label: '30 detik' },
  { seconds: 60, label: '1 menit' },
  { seconds: 300, label: '5 menit' },
]

function CardFace({ card, skip }: any) {
  const d = card.data || {}
  const st = statusOf(d)
  const fu = followDays(card, skip)
  const h = hDay(d.tanggal)
  return (
    <>
      <div className="flex items-start gap-2">
        <span className={'mt-1.5 h-2 w-2 shrink-0 rounded-full ' + DOT[st]} />
        <div className="min-w-0 flex-1 leading-snug">
          <span className="font-medium">{card.title}</span>
          {briefChips(d).map(c => (
            <span key={c} className="ml-1.5 inline-block rounded border border-brass/40 px-1.5 py-px align-middle text-[10px] font-medium leading-4 text-brass">{c}</span>
          ))}
        </div>
      </div>
      {(d.tanggal || h !== null || fu > 0 || card.last_actor) && (
        <div className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 pl-4 text-xs text-mute">
          {d.tanggal && <span>{fmtDate(d.tanggal)}</span>}
          {h !== null && <span className="font-medium text-brass">H-{h}</span>}
          {fu > 0 && <span className={'rounded px-1.5 py-0.5 font-medium ' + (st === 'merah' ? 'bg-bad/15 text-bad' : 'bg-warn/15 text-warn')}>Follow up {fu} hari</span>}
          {card.last_actor && <span className="max-w-[200px] truncate">{card.last_actor} {card.last_act} · {timeAgo(card.updated_at)}</span>}
        </div>
      )}
    </>
  )
}

// slot kosong: tinggi dianimasikan 0 -> tinggi kartu, bikin kartu lain geser halus
function ListSlot({ on, w, h, anim }: any) {
  return (
    <div className="shrink-0 overflow-hidden" style={{ width: on ? w + 12 : 0, transition: anim ? 'width 150ms ease' : 'none' }}>
      <div className="rounded-xl bg-raise/60" style={{ width: w, height: h }} />
    </div>
  )
}

function CardItem({ card, skip, drag: boardDrag, onOpen, suppressClick, filtering }: any) {
  const cardDrag = useDraggable({ id: 'card-' + card.id, disabled: filtering })
  const drop = useDroppable({ id: 'drop-card-' + card.id })
  const receivingData = boardDrag && boardDrag.type === 'data' && boardDrag.targetId === card.id
  const acceptingData = boardDrag && boardDrag.type === 'data' && boardDrag.id !== card.id
  const receivingCard = boardDrag && boardDrag.type === 'card' && boardDrag.targetId === card.id && boardDrag.id !== card.id
  return (
    <div className="mb-2">
      <div
        ref={drop.setNodeRef}
        data-card={card.id}
        onClick={() => {
          if (!suppressClick.current) onOpen(card)
        }}
        className={'select-none rounded-lg border bg-raise p-2.5 text-sm hover:border-brass/60 ' + (receivingData || receivingCard ? 'border-brass ring-2 ring-brass/40 ' : acceptingData ? 'border-brass/40 ' : 'border-line') + (cardDrag.isDragging ? ' opacity-30' : '')}
      >
        {acceptingData && (
          <div className={'mb-2 rounded border border-dashed px-2 py-1 text-center text-[10px] font-medium ' + (receivingData ? 'border-brass text-brass' : 'border-line text-mute')}>
            {receivingData ? 'Lepas detail di sini' : 'Tujuan detail booking'}
          </div>
        )}
        <div
          ref={cardDrag.setNodeRef}
          {...cardDrag.listeners}
          {...cardDrag.attributes}
          style={{ touchAction: 'none' }}
          className="cursor-grab active:cursor-grabbing"
        >
          <LabelStrip labels={card.labels || []} />
          <CardFace card={card} skip={skip} />
        </div>
      </div>
    </div>
  )
}

function ListCol({ list, cards, drag, filtering, skip, i, n, onChange, onOpen, onMove, suppressClick }: any) {
  const dh = useDraggable({ id: 'lh-' + list.id })
  const listDrop = useDroppable({ id: 'drop-list-' + list.id })
  const dateSortStorageKey = DATE_SORT_STORAGE_PREFIX + list.id
  const [dateSort, setDateSort] = useState<'manual' | 'oldest' | 'newest'>(() => {
    const saved = localStorage.getItem(dateSortStorageKey)
    return saved === 'oldest' || saved === 'newest' ? saved : 'manual'
  })
  const dateFilterStorageKey = DATE_FILTER_STORAGE_PREFIX + list.id
  const [dateFilter, setDateFilter] = useState<'all' | 'past' | 'upcoming'>(() => {
    const saved = localStorage.getItem(dateFilterStorageKey)
    return saved === 'past' || saved === 'upcoming' ? saved : 'all'
  })
  const localFiltering = filtering || dateFilter !== 'all'
  const [mode, setMode] = useState('')
  const [text, setText] = useState('')
  const [editing, setEditing] = useState(false)
  const [name, setName] = useState(list.title)
  const closed = useRef(true)
  const startEdit = () => {
    setName(list.title)
    closed.current = false
    setEditing(true)
  }
  const saveName = async (cancel = false) => {
    if (closed.current) return
    closed.current = true
    setEditing(false)
    const t = name.trim()
    if (!cancel && t && t !== list.title) {
      await api('/lists/' + list.id, 'PATCH', { title: t })
      onChange()
    }
  }
  const stop = (e: any) => e.stopPropagation()
  const btn = 'rounded px-1.5 py-0.5 text-mute hover:bg-raise hover:text-foreground disabled:opacity-30'

  const submit = async () => {
    if (!text.trim()) return
    const data = mode === 'paste' ? parseBooking(text) : {}
    const title = mode === 'paste' ? titleOf(data) || 'Booking baru' : text
    await api('/lists/' + list.id + '/cards', 'POST', { title, data })
    setText('')
    setMode('')
    onChange()
  }
  const toggleDone = async () => {
    await api('/lists/' + list.id, 'PATCH', { is_done: !list.is_done })
    onChange()
  }
  const del = async () => {
    if (confirm('Pindahkan list ini ke Arsip? List beserta kartunya akan terhapus permanen otomatis setelah 30 hari.')) {
      await api('/lists/' + list.id, 'DELETE')
      onChange()
    }
  }
  const cycleDateSort = () => {
    const next: typeof dateSort = dateSort === 'manual' ? 'oldest' : dateSort === 'oldest' ? 'newest' : 'manual'
    setDateSort(next)
    localStorage.setItem(dateSortStorageKey, next)
  }

  const src = !!drag && drag.type === 'list' && drag.id === list.id
  const rows: any[] = []
  const today = new Date()
  const todayTimestamp = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate())
  const distanceFromToday = (date: string) => {
    const timestamp = Date.parse(date + 'T00:00:00Z')
    return Number.isNaN(timestamp) ? null : Math.abs(timestamp - todayTimestamp)
  }
  const dateFilteredCards = dateFilter === 'all' ? cards : cards.filter((card: any) => {
    const date = card.data?.tanggal || ''
    const timestamp = Date.parse(date + 'T00:00:00Z')
    if (!date || Number.isNaN(timestamp)) return false
    return dateFilter === 'past' ? timestamp < todayTimestamp : timestamp >= todayTimestamp
  })
  const sortedCards = dateSort === 'manual' ? dateFilteredCards : [...dateFilteredCards].sort((a: any, b: any) => {
    const dateA = a.data?.tanggal || ''
    const dateB = b.data?.tanggal || ''
    if (!dateA) return dateB ? 1 : 0
    if (!dateB) return -1
    if (dateFilter === 'past') return dateSort === 'newest' ? dateA.localeCompare(dateB) : dateB.localeCompare(dateA)
    const distanceA = distanceFromToday(dateA)
    const distanceB = distanceFromToday(dateB)
    if (distanceA === null) return distanceB === null ? 0 : 1
    if (distanceB === null) return -1
    return dateSort === 'newest' ? distanceA - distanceB : distanceB - distanceA
  })
  sortedCards.forEach((c: any) => {
    rows.push(<CardItem key={c.id} card={c} skip={skip} drag={drag} onOpen={onOpen} suppressClick={suppressClick} filtering={localFiltering} />)
  })

  return (
    <div className="shrink-0" style={src ? { width: 0, overflow: 'hidden' } : { marginRight: 12 }}>
      <div ref={listDrop.setNodeRef} data-list={list.id} className="w-72 rounded-xl border border-line bg-panel">
        <div
          ref={dh.setNodeRef}
          {...dh.listeners}
          {...dh.attributes}
          data-list-drag-handle
          style={{ touchAction: 'none' }}
          className="flex cursor-grab items-center gap-1 px-3 py-2.5"
        >
          {editing ? (
            <input
              autoFocus
              className={INP + ' min-w-0 flex-1 font-serif font-semibold'}
              value={name}
              maxLength={190}
              onChange={e => setName(e.target.value)}
              onBlur={() => saveName()}
              onPointerDown={stop}
              onKeyDown={e => {
                if (e.key === 'Enter') saveName()
                if (e.key === 'Escape') saveName(true)
              }}
            />
          ) : (
            <h3 className="min-w-0 flex-1 cursor-text break-words font-serif font-semibold" title="Klik untuk lihat atau ubah nama" onClick={startEdit}>{list.title}</h3>
          )}
          <span className="text-xs text-mute">{localFiltering ? dateFilteredCards.length + '/' + list.cards.length : list.cards.length}</span>
          <button className={btn + (list.is_done ? ' !text-ok' : '')} title="Tandai list ini sebagai selesai, dihitung di dashboard" onPointerDown={stop} onClick={toggleDone}>✓</button>
          <button className={btn} onPointerDown={stop} onClick={del}>Hapus</button>
        </div>
        <div className="flex items-center justify-between gap-2 px-3 pt-2 text-xs text-mute">
          <span>Urutkan tanggal</span>
          <div className="flex items-center gap-1">
            <select
              className={INP + ' !w-auto !px-1.5 !py-0.5 text-xs'}
              aria-label="Filter tanggal"
              title="Tampilkan semua, tanggal terlewat, atau tanggal yang akan datang"
              value={dateFilter}
              onPointerDown={stop}
              onChange={e => {
                const next = e.target.value as typeof dateFilter
                setDateFilter(next)
                localStorage.setItem(dateFilterStorageKey, next)
              }}
            >
              <option value="all">Semua</option>
              <option value="past">Terlewat</option>
              <option value="upcoming">Akan datang</option>
            </select>
            <button
              type="button"
              className={btn + ' border border-line'}
              aria-pressed={dateSort !== 'manual'}
              aria-label={'Urutan tanggal: ' + dateSort}
              title="Klik untuk beralih antara manual, tanggal terlama, dan tanggal terbaru"
              onPointerDown={stop}
              onClick={cycleDateSort}
            >
              {dateSort === 'manual' ? 'Manual' : dateSort === 'oldest' ? 'Terlama ↑' : 'Terbaru ↓'}
            </button>
          </div>
        </div>
        <div className="px-2">{rows}</div>
        <div className="p-2">
          {mode ? (
            <div className="space-y-2">
              {mode === 'paste' ? (
                <textarea autoFocus rows={6} className={INP} placeholder="Tempel teks form booking di sini" value={text} onChange={e => setText(e.target.value)} />
              ) : (
                <input autoFocus className={INP} placeholder="Judul kartu" value={text} onChange={e => setText(e.target.value)} onKeyDown={e => e.key === 'Enter' && submit()} />
              )}
              <div className="flex items-center gap-2">
                <button className="rounded-md bg-brass px-3 py-1 text-sm font-semibold text-on-brass" onClick={submit}>{mode === 'paste' ? 'Buat dari teks' : 'Tambah'}</button>
                <button className={btn} onClick={() => { setMode(''); setText('') }}>Batal</button>
              </div>
            </div>
          ) : (
            <div className="flex gap-1 text-sm">
              <button className={btn + ' flex-1 text-left'} onClick={() => setMode('card')}>+ Kartu</button>
              <button className={btn} onClick={() => setMode('paste')}>Tempel form</button>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}

export default function Board({ id, onBack, tick }: { id: number; onBack: () => void; tick?: number }) {
  const [board, setBoard] = useState<any>(null)
  const [title, setTitle] = useState('')
  const [open, setOpen] = useState<any>(null)
  const [drag, setDrag] = useState<any>(null)
  const [autoRefreshSeconds, setAutoRefreshSeconds] = useState(() => {
    const saved = localStorage.getItem(AUTO_REFRESH_STORAGE_KEY)
    if (saved === null) return 60
    const seconds = Number(saved)
    return AUTO_REFRESH_OPTIONS.some(option => option.seconds === seconds) ? seconds : 60
  })
  const [f, setF] = useState({ q: '', date: '', month: '', status: '' })
  const dr = useRef<any>(null)
  const suppressClick = useRef(false)
  const cardPositionsBeforeMove = useRef<Map<number, CardPosition> | null>(null)
  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
  )
  const load = useCallback((previousCardPositions?: Map<number, CardPosition>) => api('/boards/' + id).then(b => {
    if (!dr.current) {
      cardPositionsBeforeMove.current = previousCardPositions || null
      setBoard(b)
    }
  }), [id])
  useEffect(() => { load() }, [load, tick])
  useEffect(() => {
    if (autoRefreshSeconds === 0) return
    const interval = window.setInterval(load, autoRefreshSeconds * 1000)
    return () => window.clearInterval(interval)
  }, [autoRefreshSeconds, load])
  useLayoutEffect(() => {
    const previousPositions = cardPositionsBeforeMove.current
    if (!previousPositions) return
    cardPositionsBeforeMove.current = null
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return

    qsa('[data-card]').forEach(card => {
      const previousPosition = previousPositions.get(Number(card.dataset.card))
      if (!previousPosition) return
      const { left, top } = card.getBoundingClientRect()
      const deltaX = previousPosition.left - left
      const deltaY = previousPosition.top - top
      if (deltaX === 0 && deltaY === 0) return

      card.animate(
        [{ transform: `translate(${deltaX}px, ${deltaY}px)` }, { transform: 'translate(0, 0)' }],
        { duration: 240, easing: 'ease-out' },
      )
    })
  }, [board])

  const upd = (p: any) => {
    dr.current = p && { ...dr.current, ...p }
    setDrag(dr.current)
  }
  const set = (k: string, v: string) => setF(p => ({ ...p, [k]: v }))
  const filtering = !!(f.q || f.date || f.month || f.status)
  const show = (c: any, skip = false) => {
    const d = c.data || {}
    const briefText = briefChips(d).join(' ')
    const labelText = (c.labels || []).map((l: any) => [l.title, l.isi].join(' ')).join(' ')
    const hay = [c.title, d.pria, d.wanita, d.urutan, d.tanggal, fmtDate(d.tanggal), d.paket, d.cetak, d.tema, d.frame, d.addon, d.catatan, d.catatan_khusus, d.penerima, d.hp, d.alamat, d.email, briefText, labelText, c.last_actor].filter(Boolean).join(' ').toLowerCase()
    if (f.q && !hay.includes(f.q.toLowerCase())) return false
    if (f.date && d.tanggal !== f.date) return false
    if (f.month && (d.tanggal || '').slice(5, 7) !== f.month) return false
    if (f.status === 'followup') return followDays(c, skip) > 0
    return !f.status || statusOf(d) === f.status
  }

  const addList = async () => {
    if (!title.trim()) return
    await api('/boards/' + id + '/lists', 'POST', { title })
    setTitle('')
    load()
  }
  const moveList = async (lid: number, pos: number) => {
    await api('/lists/' + lid + '/move', 'PATCH', { position: pos })
    load()
  }

  const toggleFollow = async () => {
    await api('/boards/' + id, 'PATCH', { no_follow: !board.no_follow })
    load()
  }

  const onDragStart = (e: any) => {
    suppressClick.current = true
    const s = String(e.active.id)
    const isList = s.startsWith('lh-')
    const isData = s.startsWith('data-')
    const isCard = s.startsWith('card-')
    const did = Number(s.slice(isList ? 3 : isData ? 5 : 5))
    const r = document.querySelector(isList ? `[data-list="${did}"]` : `[data-card="${did}"]`)!.getBoundingClientRect()
    if (isData) {
      upd({ type: 'data', id: did, h: r.height, targetId: null, anim: false })
    } else if (isCard) {
      upd({ type: 'card', id: did, h: r.height, targetId: null, anim: false })
    } else if (isList) {
      const index = board.lists.findIndex((l: any) => l.id === did)
      upd({ type: 'list', id: did, w: r.width, h: r.height, index, fromIndex: index, anim: false })
    }
    setTimeout(() => dr.current && upd({ anim: true }), 50)
  }

  const onDragMove = (e: DragMoveEvent) => {
    const d = dr.current
    if (!d) return
    const px = (e.activatorEvent as PointerEvent).clientX + e.delta.x
    if (d.type === 'data') {
      const targetId = dropTargetCardId(e)
      const validTargetId = targetId === d.id ? null : targetId
      if (validTargetId !== d.targetId) upd({ targetId: validTargetId })
      return
    }
    if (d.type === 'card') {
      const targetId = dropTargetCardId(e)
      const validTargetId = targetId === d.id ? null : targetId
      if (validTargetId !== d.targetId) upd({ targetId: validTargetId })
      if (!validTargetId) {
        const targetListId = dropTargetListId(e)
        if (targetListId !== d.targetId) upd({ targetId: targetListId })
      }
      return
    }
    if (d.type === 'list') {
      const others = qsa('[data-list]').filter(n => Number(n.dataset.list) !== d.id)
      const index = others.filter(n => { const r = n.getBoundingClientRect(); return r.left + r.width / 2 < px }).length
      if (index !== d.index) upd({ index })
      return
    }
  }

  const onDragEnd = async (e: DragEndEvent) => {
    setTimeout(() => { suppressClick.current = false }, 100)
    const d = dr.current
    if (!d || !board) return upd(null)
    const previousCardPositions = d.type === 'card' ? captureCardPositions() : undefined
    if (d.type === 'data') {
      upd(null)
      const targetId = dropTargetCardId(e)
      if (!targetId || targetId === d.id) return
      await api('/cards/' + d.id + '/transfer-data', 'PATCH', { target_id: targetId })
      return load()
    }
    if (d.type === 'card') {
      upd(null)
      const targetId = dropTargetCardId(e)
      const sourceList = board.lists.find((l: any) => l.cards.some((c: any) => c.id === d.id))
      if (!sourceList) return

      let targetList: any
      let targetIndex = 0
      if (targetId && targetId !== d.id) {
        targetList = board.lists.find((l: any) => l.cards.some((c: any) => c.id === targetId))
        targetIndex = targetList ? targetList.cards.findIndex((c: any) => c.id === targetId) : 0
      } else {
        const targetListId = dropTargetListId(e)
        targetList = board.lists.find((l: any) => l.id === targetListId)
        targetIndex = targetList ? targetList.cards.length : 0
      }
      if (!targetList) return

      const sourceIndex = sourceList.cards.findIndex((c: any) => c.id === d.id)
      if (sourceList.id === targetList.id && sourceIndex === targetIndex) return
      const sourceDateSort = localStorage.getItem(DATE_SORT_STORAGE_PREFIX + sourceList.id)
      if (sourceList.id === targetList.id && (sourceDateSort === 'oldest' || sourceDateSort === 'newest')) return

      await api('/cards/' + d.id + '/move', 'PATCH', { list_id: targetList.id, position: targetIndex })
      return load(previousCardPositions)
    }
    if (d.type === 'list') {
      if (d.index === d.fromIndex) return upd(null)
      const lists = [...board.lists]
      const [m] = lists.splice(d.fromIndex, 1)
      lists.splice(d.index, 0, m)
      setBoard({ ...board, lists })
      upd(null)
      await api('/lists/' + d.id + '/move', 'PATCH', { position: d.index })
      return load()
    }
    upd(null)
  }

  if (!board) return <p className="p-8 text-mute">Memuat board...</p>
  const total = board.lists.reduce((s: number, l: any) => s + l.cards.length, 0)
  const dl = drag && drag.type === 'list' ? drag : null
  const rows: any[] = []
  let k = 0
  board.lists.forEach((l: any, i: number) => {
    const isSrc = !!dl && dl.id === l.id
    if (!isSrc) {
      rows.push(<ListSlot key={'ls' + l.id} on={!!dl && dl.index === k} w={dl && dl.w} h={dl && dl.h} anim={dl && dl.anim} />)
      k++
    }
    rows.push(<ListCol key={l.id} list={l} cards={l.cards.filter((c: any) => show(c, !!board.no_follow || !!l.is_done))} drag={drag} filtering={filtering} skip={!!board.no_follow || !!l.is_done} i={i} n={board.lists.length} onChange={load} onOpen={setOpen} onMove={moveList} suppressClick={suppressClick} />)
  })
  rows.push(<ListSlot key="lend" on={!!dl && dl.index === k} w={dl && dl.w} h={dl && dl.h} anim={dl && dl.anim} />)
  const ghostData = drag && drag.type === 'data' ? board.lists.flatMap((l: any) => l.cards).find((c: any) => c.id === drag.id) : null
  const ghostCard = drag && drag.type === 'card' ? board.lists.flatMap((l: any) => l.cards).find((c: any) => c.id === drag.id) : null
  const ghostList = dl ? board.lists.find((l: any) => l.id === dl.id) : null

  return (
    <div className="flex h-full flex-col">
      <div className="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3">
        <h2 className="mr-auto font-serif text-xl font-semibold">{board.title}</h2>
        <label className="flex cursor-pointer items-center gap-2 text-xs text-mute" title="Centang untuk board arsip, kartu di board ini tidak diberi auto follow up">
          <input type="checkbox" className="accent-brass" checked={!!board.no_follow} onChange={toggleFollow} />
          Tanpa auto follow up
        </label>
        <label className="flex items-center gap-2 text-xs text-mute" title="Pilih interval untuk memuat ulang board otomatis">
          Auto refresh
          <select
            className={INP + ' w-auto'}
            value={autoRefreshSeconds}
            onChange={e => {
              const seconds = Number(e.target.value)
              setAutoRefreshSeconds(seconds)
              localStorage.setItem(AUTO_REFRESH_STORAGE_KEY, String(seconds))
            }}
          >
            {AUTO_REFRESH_OPTIONS.map(option => <option key={option.seconds} value={option.seconds}>{option.label}</option>)}
          </select>
        </label>
        <div className="flex w-full min-w-0 items-center gap-2 overflow-x-auto">
          <input className={INP + ' !w-auto min-w-0 flex-1'} placeholder="Cari nama mempelai..." value={f.q} onChange={e => set('q', e.target.value)} />
          <input className={INP + ' !w-40 shrink-0'} type="date" value={f.date} onChange={e => set('date', e.target.value)} />
          <select className={INP + ' !w-40 shrink-0'} value={f.month} onChange={e => set('month', e.target.value)}>
            <option value="">Semua bulan</option>
            {MONTHS.map((m, i) => <option key={m} value={String(i + 1).padStart(2, '0')}>{m}</option>)}
          </select>
          <select className={INP + ' !w-44 shrink-0'} value={f.status} onChange={e => set('status', e.target.value)}>
            <option value="">Semua status</option>
            <option value="hijau">Lengkap</option>
            <option value="kuning">Kurang</option>
            <option value="merah">Data kosong</option>
            <option value="followup">Perlu follow up</option>
          </select>
          {filtering && <button className="shrink-0 text-sm text-mute hover:text-foreground" onClick={() => setF({ q: '', date: '', month: '', status: '' })}>Reset</button>}
        </div>
      </div>
      {filtering && (() => {
        const vis = board.lists.reduce((n: number, l: any) => n + l.cards.filter((c: any) => show(c, !!board.no_follow || !!l.is_done)).length, 0)
        const tot = board.lists.reduce((n: number, l: any) => n + l.cards.length, 0)
        return <div className="border-b border-line/50 px-5 py-1 text-xs text-mute">Menampilkan <span className="font-semibold text-foreground">{vis}</span> dari {tot} kartu</div>
      })()}
      <DndContext sensors={sensors} collisionDetection={pointerWithin} onDragStart={onDragStart} onDragMove={onDragMove} onDragEnd={onDragEnd} onDragCancel={() => {
        upd(null)
        setTimeout(() => { suppressClick.current = false }, 100)
      }}>
        <div className="flex flex-1 items-start overflow-auto p-4">
          {rows}
          <div className="w-72 shrink-0 rounded-xl border border-dashed border-line p-2">
            <div className="flex gap-2">
              <input className={INP} placeholder="Nama list baru" value={title} onChange={e => setTitle(e.target.value)} onKeyDown={e => e.key === 'Enter' && addList()} />
              <button className="rounded-md bg-brass px-3 text-sm font-semibold text-on-brass" onClick={addList}>+ List</button>
            </div>
          </div>
        </div>
        <DragOverlay dropAnimation={null}>
          {ghostData ? (
            <div className="min-w-40 max-w-56 rounded-lg border border-brass/60 bg-raise p-3 text-sm shadow-xl shadow-black/50">
              <div className="text-[10px] font-semibold uppercase tracking-wide text-brass">Detail booking</div>
              <div className="mt-1 truncate font-medium">{ghostData.title}</div>
            </div>
          ) : ghostCard ? (
            <div className="w-64 rounded-lg border border-brass/60 bg-raise p-2.5 text-sm shadow-xl shadow-black/50">
              <CardFace card={ghostCard} skip={false} />
            </div>
          ) : ghostList ? (
            <div className="w-72 rotate-2 rounded-xl border border-brass/50 bg-panel shadow-2xl shadow-black/60">
              <div className="px-3 py-2.5 font-serif font-semibold">{ghostList.title}</div>
              <div className="space-y-2 px-2 pb-3">
                {ghostList.cards.map((c: any) => <div key={c.id} className="rounded-lg border border-line bg-raise p-2.5 text-sm">{c.title}</div>)}
              </div>
            </div>
          ) : null}
        </DragOverlay>
      </DndContext>
      <div className="flex items-center justify-between border-t border-line px-5 py-2 text-xs text-mute">
        <button className="hover:text-foreground" onClick={onBack}>Ganti board</button>
        <span>{filtering ? 'Filter aktif, geser kartu dimatikan. ' : ''}{board.lists.length} kolom, {total} kartu</span>
      </div>
      {open && <CardModal card={board.lists.flatMap((l: any) => l.cards).find((c: any) => c.id === open.id) || open} onClose={() => setOpen(null)} onSaved={() => { setOpen(null); load() }} onRefresh={load} />}
    </div>
  )
}
