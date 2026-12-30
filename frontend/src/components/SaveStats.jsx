import React, { useState } from 'react';
import { Download } from 'lucide-react';

const colors = ['#34d399', '#60bbff', '#fbbf24', '#c4a2ff'];
const white = '#f1f5f9', muted = '#a7b8cd';

export function renderStats({ type, name, teamName, points, solved, members, series, charts, solves }, now) {
  const counts = new Map();
  for (const solve of solves) {
    const key = solve.category || 'Miscellaneous';
    counts.set(key, (counts.get(key) || 0) + 1);
  }
  const categories = [...counts].sort((a, b) => b[1] - a[1]);
  const failed = Number(charts?.success_vs_failed?.find(d => d.name === 'Failed')?.value ?? 0);
  const canvas = document.createElement('canvas');
  const bottom = 670 + members.length * 44;
  const width = 1200;
  const height = bottom + 164 + Math.max(1, Math.ceil(categories.length / 2)) * 48;
  canvas.width = 800;
  canvas.height = Math.round(height * canvas.width / width);
  const ctx = canvas.getContext('2d');
  ctx.scale(canvas.width / width, canvas.height / height);
  const rect = (x, y, w, h, color) => {
    ctx.fillStyle = color;
    ctx.fillRect(x, y, w, h);
  };
  const text = (value, x, y, size, color = white, width = 1080, align = 'left') => {
    ctx.fillStyle = color;
    ctx.font = 'bold ' + size + 'px Arial, sans-serif';
    ctx.textAlign = align;
    ctx.fillText(String(value), x, y, width);
  };
  rect(0, 0, width, height, '#151c28');
  rect(0, 0, 1200, 8, colors[0]);
  text('Hack4HNU', 60, 70, 34, colors[0]);
  const timestamp = now.toLocaleString();
  text(type === 'Team' ? timestamp : 'PROFILE  /  ' + timestamp, 1140, 68, 21, muted, 800, 'right');
  text(name, 60, 156, 60);
  if (teamName) text(teamName, 60, 194, 24, muted);
  const attempts = Number(solved) + failed;
  const rate = attempts ? Math.round(solved / attempts * 100) + '%' : '—';
  [['POINTS', points], ['SOLVED', solved], ['FAILED', failed], ['SUCCESS RATE', rate]].forEach(([label, value], i) => {
    const x = 60 + i * 273;
    rect(x, 224, 261, 114, '#222e40');
    text(label, x + 22, 261, 19, muted);
    text(value, x + 22, 316, 44, colors[i], 220);
  });
  text('Score progression', 60, 400, 29);
  const peak = Math.max(4, ...series.flatMap(row => members.map(m => Number(row[m.username]) || 0)));
  for (let i = 0; i <= 4; i++) {
    const y = 606 - i * 42;
    rect(148, y, 960, 1, '#37465d');
    text(Math.round(peak * i / 4), 130, y + 6, 18, muted, 74, 'right');
  }
  const intervals = Math.min(6, series.length - 1);
  for (let tick = 0; tick <= intervals; tick++) {
    const i = Math.round(tick * (series.length - 1) / intervals);
    text(series[i].time, 148 + 960 * i / (series.length - 1), 642, 18, muted, 94, 'center');
  }
  members.forEach((m, index) => {
    const color = colors[index % colors.length];
    ctx.beginPath();
    series.forEach((row, i) => {
      const x = 148 + 960 * i / (series.length - 1);
      const y = 606 - (Number(row[m.username]) || 0) * 168 / peak;
      ctx.lineTo(x, y);
    });
    ctx.strokeStyle = color;
    ctx.lineWidth = 4;
    ctx.stroke();
    const y = 700 + index * 44;
    rect(60, y - 16, 16, 16, color);
    text(m.username, 94, y, 23, white, 760);
    text(m.points + ' pts', 1140, y, 23, color, 240, 'right');
  });
  text('Solves by category', 60, bottom + 62, 29);
  if (!categories.length) text('No solves yet', 60, bottom + 113, 22, muted);
  categories.forEach(([category, count], i) => {
    const x = 60 + i % 2 * 558, y = bottom + 113 + Math.floor(i / 2) * 48;
    text(category, x, y, 21, white, 375);
    text(count + '  ·  ' + Math.round(100 * count / solves.length) + '%', x + 520, y, 20, colors[0], 138, 'right');
  });
  text('Holy Name University   /   Falcon Devs', 60, height - 32, 18, muted);
  return canvas;
}

export default function SaveStats(props) {
  const [error, setError] = useState(false);
  function save() {
    setError(false);
    try {
      const now = new Date();
      const link = document.createElement('a');
      link.download = 'Hack4HNU-' + props.type + '-' + now.toISOString().replace(/[:.]/g, '-') + '.png';
      link.href = renderStats(props, now).toDataURL('image/png');
      link.click();
    } catch {
      setError(true);
    }
  }
  return (
    <div className="mt-2">
      <button type="button" disabled={!props.ready} onClick={save} title="Save stats as PNG" aria-label="Save stats as PNG"
        className="inline-flex items-center gap-1 rounded-md border border-emerald-500/40 px-2 py-1 text-[11px] leading-4 font-mono font-bold text-emerald-300 hover:bg-emerald-900 disabled:opacity-40">
        <Download size={12} aria-hidden="true" /> Save
      </button>
      {error && <p role="alert" className="mt-2 text-sm text-rose-300">Could not save the PNG. Please try again.</p>}
    </div>
  );
}
