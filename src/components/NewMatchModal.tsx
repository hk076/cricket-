import { FormEvent, useState } from 'react';
import { Coins, X } from 'lucide-react';
import { MatchState } from '../types/scoring';
import { buildNewMatch } from '../engine/scoringEngine';
import CoinToss from './three/CoinToss';
import type { CoinFace } from './three/CoinToss3D';
import { haptic } from '../lib/device';
import { useI18n } from '../lib/i18n';

interface NewMatchModalProps {
  currentMatch: MatchState;
  onClose: () => void;
  onCreate: (match: MatchState) => void;
}

export default function NewMatchModal({ currentMatch, onClose, onCreate }: NewMatchModalProps) {
  const [tournamentName, setTournamentName] = useState(currentMatch.tournamentName);
  const [teamAName, setTeamAName] = useState(currentMatch.teamA.name);
  const [teamAShort, setTeamAShort] = useState(currentMatch.teamA.short);
  const [teamBName, setTeamBName] = useState(currentMatch.teamB.name);
  const [teamBShort, setTeamBShort] = useState(currentMatch.teamB.short);
  const [overs, setOvers] = useState(currentMatch.overs);
  const [tossWinner, setTossWinner] = useState<'A' | 'B'>('A');
  const [tossDecision, setTossDecision] = useState<'bat' | 'bowl'>('bat');
  const { t } = useI18n();

  // Toss flow: Team A calls, coin flips (3D), winner is set automatically.
  const [call, setCall] = useState<CoinFace>('heads');
  const [coin, setCoin] = useState<CoinFace | null>(null);
  const [flipKey, setFlipKey] = useState(0);
  const [flipping, setFlipping] = useState(false);
  const [tossText, setTossText] = useState<string | null>(null);

  const flipCoin = () => {
    if (flipping) return;
    haptic(20);
    const result: CoinFace = Math.random() < 0.5 ? 'heads' : 'tails';
    setTossText(null);
    setCoin(result);
    setFlipKey((k) => k + 1);
    setFlipping(true);
  };

  const onFlipDone = () => {
    if (!coin) return;
    setFlipping(false);
    const winner: 'A' | 'B' = coin === call ? 'A' : 'B';
    setTossWinner(winner);
    haptic([30, 40, 30]);
    const name = winner === 'A' ? teamAName || 'Team A' : teamBName || 'Team B';
    setTossText(`${coin === 'heads' ? t('toss.heads') : t('toss.tails')}! ${name} ${t('toss.won')}`);
  };

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    const teamA = {
      ...currentMatch.teamA,
      name: teamAName.trim() || 'Team A',
      short: (teamAShort.trim() || 'TMA').slice(0, 4).toUpperCase(),
    };
    const teamB = {
      ...currentMatch.teamB,
      name: teamBName.trim() || 'Team B',
      short: (teamBShort.trim() || 'TMB').slice(0, 4).toUpperCase(),
    };
    onCreate(
      buildNewMatch({
        tournamentName,
        overs: Math.max(1, Math.min(50, Number(overs) || 10)),
        teamA,
        teamB,
        tossWinnerTeamId: tossWinner === 'A' ? teamA.id : teamB.id,
        tossDecision,
      }),
    );
  };

  return (
    <div
      className="hk-legacy hk-no-print fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#0B1F4D]/50 p-0 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="new-match-title"
    >
      <div className="w-full max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-xl overflow-hidden max-h-[92vh] overflow-y-auto">
        <div className="flex items-center justify-between px-5 py-4 border-b border-slate-100">
          <h2 id="new-match-title" className="text-base font-bold text-[#0B1F4D]">
            {t('action.newMatch')}
          </h2>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="p-5 space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">
              Tournament Name
            </label>
            <input
              type="text"
              value={tournamentName}
              onChange={(e) => setTournamentName(e.target.value)}
              className="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-lg"
            />
          </div>

          <div className="grid grid-cols-3 gap-2.5">
            <div className="col-span-2">
              <label className="block text-xs font-semibold text-slate-600 mb-1">Team A</label>
              <input
                type="text"
                value={teamAName}
                onChange={(e) => setTeamAName(e.target.value)}
                className="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-lg"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Code</label>
              <input
                type="text"
                maxLength={4}
                value={teamAShort}
                onChange={(e) => setTeamAShort(e.target.value.toUpperCase())}
                className="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-lg uppercase"
              />
            </div>
          </div>

          <div className="grid grid-cols-3 gap-2.5">
            <div className="col-span-2">
              <label className="block text-xs font-semibold text-slate-600 mb-1">Team B</label>
              <input
                type="text"
                value={teamBName}
                onChange={(e) => setTeamBName(e.target.value)}
                className="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-lg"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Code</label>
              <input
                type="text"
                maxLength={4}
                value={teamBShort}
                onChange={(e) => setTeamBShort(e.target.value.toUpperCase())}
                className="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-lg uppercase"
              />
            </div>
          </div>

          <div className="rounded-xl border border-amber-200 bg-amber-50/60 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="text-xs font-bold text-[#0B1F4D] inline-flex items-center gap-1.5">
                <Coins className="w-4 h-4 text-amber-600" /> {t('match.toss')}: {teamAShort || 'A'} {t('toss.call')}
              </div>
              <div className="flex items-center gap-1 rounded-lg bg-white p-1 border border-amber-200" role="radiogroup">
                {(['heads', 'tails'] as CoinFace[]).map((f) => (
                  <button
                    key={f}
                    type="button"
                    role="radio"
                    aria-checked={call === f}
                    onClick={() => setCall(f)}
                    className={`px-2.5 py-1 text-xs font-semibold rounded-md cursor-pointer ${call === f ? 'bg-[#0B1F4D] text-white' : 'text-slate-700'}`}
                  >
                    {f === 'heads' ? t('toss.heads') : t('toss.tails')}
                  </button>
                ))}
              </div>
            </div>
            <CoinToss result={coin} flipKey={flipKey} onDone={onFlipDone} />
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="text-xs font-semibold text-[#0B1F4D] min-h-[1rem]" aria-live="polite">
                {tossText}
              </span>
              <button
                type="button"
                onClick={flipCoin}
                disabled={flipping}
                className="px-3.5 py-2 text-xs font-bold text-[#3b2600] bg-amber-400 hover:bg-amber-500 rounded-lg disabled:opacity-50 cursor-pointer"
              >
                {t('action.flipCoin')}
              </button>
            </div>
          </div>

          <div className="grid grid-cols-3 gap-2.5">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Overs</label>
              <input
                type="number"
                min={1}
                max={50}
                value={overs}
                onChange={(e) => setOvers(Number(e.target.value))}
                className="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-lg hk-tabular"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Toss Won</label>
              <select
                value={tossWinner}
                onChange={(e) => setTossWinner(e.target.value as 'A' | 'B')}
                className="w-full px-2.5 py-2.5 text-sm border border-slate-300 rounded-lg bg-white"
              >
                <option value="A">{teamAShort || 'Team A'}</option>
                <option value="B">{teamBShort || 'Team B'}</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Elected To</label>
              <select
                value={tossDecision}
                onChange={(e) => setTossDecision(e.target.value as 'bat' | 'bowl')}
                className="w-full px-2.5 py-2.5 text-sm border border-slate-300 rounded-lg bg-white"
              >
                <option value="bat">Bat</option>
                <option value="bowl">Bowl</option>
              </select>
            </div>
          </div>

          <div className="flex items-center justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2.5 text-sm font-semibold text-slate-700 rounded-lg hover:bg-slate-100 cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              className="px-5 py-2.5 text-sm font-semibold text-white bg-[#C2410C] hover:bg-[#9a3412] rounded-lg cursor-pointer"
            >
              Start Match
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
