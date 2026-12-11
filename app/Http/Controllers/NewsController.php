<?php

namespace App\Http\Controllers;

use App\Models\NewsItem;
use App\News\NewsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Share-market headlines from public feeds. Information only. */
class NewsController extends Controller
{
    public function index(Request $request)
    {
        $region = in_array($request->query('region'), ['india', 'global'], true) ? $request->query('region') : 'all';
        $q = trim((string) $request->query('q', ''));

        $items = NewsItem::query()
            ->when($region !== 'all', fn ($w) => $w->where('region', $region))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('summary', 'like', "%{$q}%")->orWhere('title_hinglish', 'like', "%{$q}%")->orWhere('title_hindi', 'like', "%{$q}%")))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('news', [
            'items' => $items,
            'region' => $region,
            'q' => $q,
            'last' => Cache::get('news:last_fetch'),
        ]);
    }

    public function refresh(NewsService $news)
    {
        $r = $news->fetch();

        return redirect()->route('news.index')->with('status', __('News updated: :count new items.', ['count' => $r['added']]));
    }
}
