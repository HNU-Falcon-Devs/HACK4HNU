import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ChevronDown, Lightbulb, LockKeyhole, LockOpen, X } from 'lucide-react';
import { api } from '../services/api';

function useHints(challengeId) {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const requestId = useRef(0);
  const refresh = useCallback(async () => {
    const id = ++requestId.current;
    const res = await api.getHints(challengeId);
    if (id !== requestId.current) return;
    if (res.status === 'success') {
      setData(res);
      setError('');
    } else {
      setError(res.message);
    }
  }, [challengeId]);

  useEffect(() => {
    refresh();
    window.addEventListener('hnu:announcements', refresh);
    return () => {
      ++requestId.current;
      window.removeEventListener('hnu:announcements', refresh);
    };
  }, [refresh]);

  const submit = async (request) => {
    setBusy(true);
    setError('');
    const res = await request();
    await refresh();
    if (res.status !== 'success') setError(res.message);
    setBusy(false);
    return res;
  };
  return { data, busy, error, refresh, submit };
}

const price = cost => cost === 0 ? 'Free' : cost + (cost === 1 ? ' point' : ' points');
const primary = 'rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 px-3 py-2 font-bold disabled:opacity-50';

export default function ChallengeHints({ challengeId }) {
  const { data, busy, error, refresh, submit } = useHints(challengeId);
  const [open, setOpen] = useState(false);
  const [expanded, setExpanded] = useState(null);
  const [confirming, setConfirming] = useState(null);
  const [revealed, setRevealed] = useState(null);

  const unlock = async (hint, confirmed) => {
    const res = await submit(() => api.unlockHint(challengeId, hint, confirmed));
    setConfirming(null);
    if (res.status === 'success') {
      setRevealed({ id: hint.id, content: res.content });
      setExpanded(hint.id);
    }
  };

  return (
    <section className="rounded-xl border border-amber-400/30 bg-[#151b24] text-xs font-mono">
      <button type="button" aria-expanded={open} className="flex w-full items-center gap-2 p-3.5 font-bold text-amber-300 hover:text-amber-200"
        onClick={() => {
          if (!open) refresh();
          setOpen(!open);
          setConfirming(null);
        }}>
        <Lightbulb size={17} aria-hidden="true" /> Hints
        {data && <span className="rounded bg-amber-400/10 px-1.5">{data.hints.length}</span>}
        <ChevronDown size={16} className={`ml-auto transition-transform ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
      </button>
      {open && (
        <div className="px-3.5 pb-3.5 space-y-2">
          {!data && !error && <p className="text-slate-400">Loading hints…</p>}
          {data?.hints.length === 0 && <p className="text-slate-400">No hints published yet.</p>}
          {data?.hints.length > 0 && data.balance !== null && (
            <p className="text-slate-300 pb-1">Team balance <strong className="text-white">{data.balance} pts</strong></p>
          )}
          {data?.hints.map((hint, index) => {
            const content = hint.content ?? (revealed?.id === hint.id ? revealed.content : null);
            const shown = expanded === hint.id && content != null;
            const pending = confirming?.id === hint.id && confirming.cost === hint.cost && content == null;
            const affordable = !hint.cost || data.balance >= hint.cost;
            return (
              <div key={hint.id} className="rounded-lg border border-[#344054] bg-[#222a38]">
                <button type="button" disabled={busy} aria-expanded={shown || pending}
                  className="flex w-full items-center justify-between gap-3 p-3 font-bold hover:bg-white/5 rounded-lg disabled:opacity-60"
                  onClick={() => {
                    setConfirming(null);
                    setExpanded(null);
                    if (content != null) setExpanded(shown ? null : hint.id);
                    else if (hint.cost === 0) unlock(hint, false);
                    else if (!pending) setConfirming(hint);
                  }}>
                  <span>Hint {index + 1}</span>
                  {content != null ? (
                    <span className="flex items-center gap-1.5 text-emerald-400"><LockOpen size={14} />{shown ? 'Hide' : 'View hint'}</span>
                  ) : (
                    <span className="flex items-center gap-1.5 text-amber-300"><LockKeyhole size={14} />{price(hint.cost)}</span>
                  )}
                </button>
                {shown && <p className="px-3 pb-3 font-sans text-sm leading-relaxed text-slate-200 whitespace-pre-wrap break-words">{content}</p>}
                {pending && (
                  <div className="px-3 pb-3 space-y-3 leading-relaxed text-slate-200">
                    <p>{data.balance === null ? 'Join a team to unlock paid hints.' : affordable
                      ? `Spend ${price(hint.cost)} to unlock this hint for your entire team? Your team will have ${data.balance - hint.cost} points left.`
                      : `Your team needs ${price(hint.cost - data.balance)} more to unlock this hint.`}</p>
                    <div className="flex items-center gap-3">
                      {affordable && <button type="button" disabled={busy} className={primary} onClick={() => unlock(hint, true)}>Unlock for {price(hint.cost)}</button>}
                      <button type="button" disabled={busy} className="p-2 text-slate-300 hover:text-white" onClick={() => setConfirming(null)}>Cancel</button>
                    </div>
                  </div>
                )}
              </div>
            );
          })}
          {error && <p role="alert" className="text-rose-300">{error} <button type="button" className="underline" onClick={refresh}>Refresh</button></p>}
        </div>
      )}
    </section>
  );
}

const emptyHint = { content: '', cost: '0' };

export function ManageHints({ challenge, onClose }) {
  const { data, error, busy, submit, refresh } = useHints(challenge.id);
  const [draft, setDraft] = useState(emptyHint);
  const [message, setMessage] = useState('');

  const save = async event => {
    event.preventDefault();
    setMessage('');
    const res = await submit(() => api.saveHint(challenge.id, { ...draft, cost: Number(draft.cost) }));
    if (res.status === 'success') {
      setMessage(draft.id ? 'Hint updated.' : res.published ? 'Hint published and announced.' : 'Hint saved for release.');
      setDraft(emptyHint);
    }
  };

  const remove = async hint => {
    if (!confirm('Delete this hint and its announcement? Teams will get back any points spent on it.')) return;
    setMessage('');
    const res = await submit(() => api.deleteHint(challenge.id, hint.id));
    if (res.status === 'success') {
      if (draft.id === hint.id) setDraft(emptyHint);
      setMessage('Hint deleted.');
    }
  };

  return (
    <div className="modal-backdrop bg-black/65 backdrop-blur-sm">
      <section role="dialog" aria-modal="true" aria-label="Manage hints" className="bg-[#222a38] border border-[#344054] rounded-2xl shadow-xl w-full max-w-lg p-5 font-mono text-xs space-y-4">
        <header className="flex items-start justify-between gap-4">
          <div className="min-w-0">
            <h2 className="flex gap-2 items-center font-bold text-base text-amber-300"><Lightbulb size={18} />Challenge hints</h2>
            <p className="mt-1 break-words text-slate-200">{challenge.title}</p>
          </div>
          <button type="button" aria-label="Close hints" disabled={busy} onClick={onClose} className="p-1 text-slate-400 hover:text-white"><X size={18} /></button>
        </header>
        <div className="space-y-2 max-h-[32vh] overflow-y-auto">
          {data?.hints.map((hint, index) => (
            <div key={hint.id} className="rounded-xl border border-[#344054] p-3 bg-[#151b24]">
              <div className="flex items-center gap-3">
                <strong>Hint {index + 1}</strong>
                <span className="text-amber-300">{price(hint.cost)}</span>
                <button disabled={busy} className="ml-auto text-emerald-400" onClick={() => { setDraft(hint); setMessage(''); }}>Edit</button>
                <button disabled={busy} className="text-rose-300" onClick={() => remove(hint)}>Delete</button>
              </div>
              <p className="mt-2 text-sm font-sans text-slate-300 whitespace-pre-wrap break-words">{hint.content}</p>
            </div>
          ))}
        </div>
        <form onSubmit={save} className="space-y-3">
          <label className="block text-slate-200 font-bold">
            {draft.id ? 'Edit hint' : 'New hint'}
            <textarea required rows={3} maxLength={4000} value={draft.content} placeholder="Give players a clue…"
              onChange={e => setDraft({ ...draft, content: e.target.value })}
              className="mt-1.5 block w-full bg-[#151b24] rounded-lg p-3 font-sans text-sm font-normal border border-[#344054] focus:border-amber-400 outline-none" />
          </label>
          <label className="flex items-center gap-3 text-slate-300">Point cost
            <input type="number" min="0" step="1" max="2147483647" required value={draft.cost}
              onChange={e => setDraft({ ...draft, cost: e.target.value })}
              className="w-24 rounded-lg p-2 bg-[#151b24] border border-[#344054] text-white" />
            <span className="text-slate-400">0 = free</span>
          </label>
          <p className="text-slate-400 leading-relaxed">{draft.id ? 'Teams keep their unlocks. Editing does not post a new announcement.'
            : challenge.is_enabled ? 'Publishing announces the challenge name. The hint text stays hidden.'
            : 'This hint will be announced when you enable the challenge.'}</p>
          {error && <p role="alert" className="text-rose-300">{error} <button type="button" className="underline" onClick={refresh}>Refresh</button></p>}
          {message && <p role="status" className="text-emerald-400">{message}</p>}
          <div className="flex justify-end items-center gap-4">
            {draft.id && <button type="button" disabled={busy} onClick={() => setDraft(emptyHint)}>Cancel edit</button>}
            <button type="submit" className={primary} disabled={!data || busy || !draft.content.trim()}>
              {busy ? 'Saving…' : draft.id ? 'Save changes' : challenge.is_enabled ? 'Publish hint' : 'Save hint'}
            </button>
          </div>
        </form>
      </section>
    </div>
  );
}
