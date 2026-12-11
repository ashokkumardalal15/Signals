<div class="lang-switch" role="group" aria-label="Language / Bhasha">
    @foreach (config('app.available_locales') as $code => $name)
        <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code === 'hinglish' ? 'hi-Latn' : $code }}"
           @class(['active' => app()->getLocale() === $code]) @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $code === 'en' ? 'EN' : $name }}</a>
    @endforeach
</div>
