import { FormEvent, useState } from 'react';
import { X } from 'lucide-react';
import { MatchState } from '../types/scoring';
import { buildNewMatch } from '../engine/scoringEngine';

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
      className="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#0B1F4D]/50 p-0 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="new-match-title"
    >
      <div className="w-full max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-xl overflow-hidden">
        <div className="flex items-center justify-between px-5 py-4 border-b border-slate-100">
          <h2 id="new-match-title" className="text-base font-bold text-[#0B1F4D]">
            Start New Match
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
              className="px-5 py-2.5 text-sm font-semibold text-white bg-[#FF7A00] hover:bg-[#e56d00] rounded-lg cursor-pointer"
            >
              Start Match
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
