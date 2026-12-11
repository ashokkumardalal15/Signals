<?php

namespace App\Http\Controllers;

use App\MarketData\SignalExtractor;
use App\Models\TradeJournal;
use Illuminate\Http\Request;

/** Personal notes only - nothing here places orders or gives advice. */
class JournalController extends Controller
{
    public function index()
    {
        return view('journal', [
            'entries' => TradeJournal::orderByDesc('entry_date')->orderByDesc('id')->paginate(20),
            'latest' => SignalExtractor::latest(),
            'labels' => SignalExtractor::LABELS,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'decision_note' => ['required', 'string', 'max:5000'],
            'next_day_result' => ['nullable', 'string', 'max:5000'],
        ]);

        // Signals are captured server-side from the latest stored snapshots.
        $latest = SignalExtractor::latest();

        TradeJournal::create($data + [
            'signals' => $latest['signals'],
            'signals_as_of' => $latest['as_of'],
        ]);

        return redirect()->route('journal.index')->with('status', __('Journal entry saved.'));
    }

    public function updateResult(Request $request, TradeJournal $entry)
    {
        $data = $request->validate(['next_day_result' => ['nullable', 'string', 'max:5000']]);
        $entry->update($data);

        return redirect()->route('journal.index')->with('status', __('Next-day result saved.'));
    }
}
