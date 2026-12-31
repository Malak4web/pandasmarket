@php
    $seo = $seo ?? [
        'title' => 'باندا | PANDA — على ذوقك، في سلة واحدة',
        'description' => 'متجر باندا مصر الإلكتروني — تسوق أونلاين بالدفع عند الاستلام ومعاينة كاملة قبل الدفع وشحن سريع لجميع محافظات مصر.',
        'canonical' => url('/'),
        'robots' => 'index, follow',
        'og_type' => 'website',
        'og_image' => url('/images/brand/panda-3d-ar-dark.png'),
        'schemas' => null,
        'ssr' => ['type' => 'none'],
    ];
    $ssr = $seo['ssr'] ?? ['type' => 'none'];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#211D1B">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="باندا">

    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}">
    <meta name="robots" content="{{ $seo['robots'] ?? 'index, follow' }}">
    @if(config('seo.google_site_verification'))
        <meta name="google-site-verification" content="{{ config('seo.google_site_verification') }}">
    @endif
    <link rel="canonical" href="{{ $seo['canonical'] }}">
    <link rel="alternate" hreflang="{{ config('seo.hreflang', 'ar-EG') }}" href="{{ $seo['canonical'] }}">
    <link rel="alternate" hreflang="x-default" href="{{ $seo['canonical'] }}">

    <!-- Open Graph -->
    <meta property="og:site_name" content="{{ config('seo.site_name', 'باندا | PANDA') }}">
    <meta property="og:locale" content="{{ config('seo.locale', 'ar_EG') }}">
    <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    <meta property="og:image" content="{{ $seo['og_image'] }}">
    @if(!empty($seo['product_meta']))
        <meta property="product:price:amount" content="{{ $seo['product_meta']['price'] }}">
        <meta property="product:price:currency" content="{{ $seo['product_meta']['currency'] }}">
        <meta property="product:availability" content="{{ $seo['product_meta']['availability'] }}">
    @endif

    <!-- Twitter / X Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo['title'] }}">
    <meta name="twitter:description" content="{{ $seo['description'] }}">
    <meta name="twitter:image" content="{{ $seo['og_image'] }}">

    <!-- AI & Feed Discovery -->
    <link rel="sitemap" type="application/xml" title="Sitemap" href="/sitemap.xml">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/images/brand/panda-3d-avatar.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&family=Rubik:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @if(!empty($seo['schemas']))
        <script type="application/ld+json">{!! json_encode($seo['schemas'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app">
        {{-- Semantic Server-Rendered Snapshot for Search Engines, AI Crawlers (GPTBot, ClaudeBot, PerplexityBot), and Instant Content Discovery. Replaced cleanly when Vue 3 mounts. --}}
        @if(($ssr['type'] ?? 'none') !== 'none')
            <div class="container" style="padding:24px 16px; max-width:1120px; margin:0 auto;">
                <header style="margin-bottom:20px; padding-bottom:12px; border-bottom:1px solid #e5e0d8;">
                    <a href="/" style="font-weight:800; font-size:20px; text-decoration:none; color:#211D1B;">باندا | PANDA — متجر باندا مصر</a>
                    <nav aria-label="التنقل الرئيسي" style="margin-top:8px; display:flex; gap:14px; flex-wrap:wrap; font-size:14px;">
                        <a href="/">الرئيسية</a>
                        <a href="/faq">الأسئلة الشائعة</a>
                        <a href="/shipping">سياسة الشحن</a>
                        <a href="/returns">الاستبدال والاسترجاع</a>
                        <a href="/track">تتبع طلبك</a>
                        <a href="/about">من نحن</a>
                        <a href="/contact">خدمة العملاء</a>
                    </nav>
                </header>

                <main>
                    @if($ssr['type'] === 'home')
                        <h1>{{ $ssr['h1'] }}</h1>
                        <p>{{ $ssr['summary'] }}</p>

                        @if(!empty($ssr['categories']))
                            <section aria-label="أقسام المتجر">
                                <h2>أقسام متجر باندا مصر</h2>
                                <ul>
                                    @foreach($ssr['categories'] as $cat)
                                        <li>
                                            <a href="/category/{{ $cat->slug }}">{{ $cat->name }} ({{ $cat->products_count }} منتج)</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        @if(!empty($ssr['products']))
                            <section aria-label="أبرز المنتجات">
                                <h2>أحدث وأقوى منتجات باندا مصر</h2>
                                <ul>
                                    @foreach($ssr['products'] as $p)
                                        <li>
                                            <article>
                                                <h3><a href="/p/{{ $p->slug }}">{{ $p->title }}</a></h3>
                                                <p>السعر: {{ number_format((float) $p->selling_price, 0) }} ج.م — {{ $p->stock > 0 ? 'متوفر للشحن الفوري' : 'غير متوفر حالياً' }}</p>
                                            </article>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        @if(!empty($ssr['faqs']))
                            <section aria-label="الأسئلة الشائعة">
                                <h2>الأسئلة الشائعة عن متجر باندا مصر</h2>
                                @foreach($ssr['faqs'] as $faq)
                                    <article>
                                        <h3>{{ $faq['q'] }}</h3>
                                        <p>{{ $faq['a'] }}</p>
                                    </article>
                                @endforeach
                            </section>
                        @endif
                    @elseif($ssr['type'] === 'category')
                        <nav aria-label="مسار التنقل">
                            <a href="/">الرئيسية</a> / <span>{{ $ssr['category']->name }}</span>
                        </nav>
                        <h1>{{ $ssr['h1'] }}</h1>
                        <p>{{ $ssr['summary'] }}</p>

                        @if(!empty($ssr['subcategories']) && $ssr['subcategories']->isNotEmpty())
                            <section aria-label="الأقسام الفرعية">
                                <h2>الأقسام الفرعية</h2>
                                <ul>
                                    @foreach($ssr['subcategories'] as $sub)
                                        <li><a href="/category/{{ $sub->slug }}">{{ $sub->name }}</a></li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        @if(!empty($ssr['products']))
                            <section aria-label="منتجات القسم">
                                <h2>منتجات {{ $ssr['category']->name }}</h2>
                                <ul>
                                    @foreach($ssr['products'] as $p)
                                        <li>
                                            <article>
                                                <h3><a href="/p/{{ $p->slug }}">{{ $p->title }}</a></h3>
                                                <p>السعر: {{ number_format((float) $p->selling_price, 0) }} ج.م</p>
                                            </article>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                    @elseif($ssr['type'] === 'product')
                        @php $p = $ssr['product']; @endphp
                        <nav aria-label="مسار التنقل">
                            @foreach($ssr['breadcrumbs'] as $idx => $bc)
                                @if($idx > 0) / @endif
                                <a href="{{ $bc['url'] }}">{{ $bc['name'] }}</a>
                            @endforeach
                        </nav>
                        <article>
                            <h1>{{ $p->title }}</h1>
                            <p><strong>السعر: {{ number_format((float) $p->selling_price, 0) }} ج.م</strong>
                                @if($p->compare_at_price > $p->selling_price)
                                    (بدلاً من {{ number_format((float) $p->compare_at_price, 0) }} ج.م)
                                @endif
                                — {{ $p->stock > 0 ? 'متوفر للشحن الفوري في مصر' : 'غير متوفر حالياً' }} — الدفع عند الاستلام ومعاينة قبل الدفع.
                            </p>
                            @if($p->short_pitch)
                                <p>{{ $p->short_pitch }}</p>
                            @endif
                            @if(!empty($p->features))
                                <section>
                                    <h2>مميزات {{ $p->title }}</h2>
                                    <ul>
                                        @foreach($p->features as $feat)
                                            <li>{{ $feat }}</li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                            @if($p->description)
                                <section>
                                    <h2>وصف المنتج</h2>
                                    <p>{{ $p->description }}</p>
                                </section>
                            @endif
                            @if(!empty($ssr['faqs']))
                                <section>
                                    <h2>الأسئلة الشائعة حول {{ $p->title }}</h2>
                                    @foreach($ssr['faqs'] as $faq)
                                        <h3>{{ $faq['q'] }}</h3>
                                        <p>{{ $faq['a'] }}</p>
                                    @endforeach
                                </section>
                            @endif
                            @if(!empty($ssr['related']) && $ssr['related']->isNotEmpty())
                                <section>
                                    <h2>منتجات مشابهة قد تعجبك</h2>
                                    <ul>
                                        @foreach($ssr['related'] as $rel)
                                            <li><a href="/p/{{ $rel->slug }}">{{ $rel->title }} — {{ number_format((float) $rel->selling_price, 0) }} ج.م</a></li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                        </article>
                    @elseif($ssr['type'] === 'info')
                        <article>
                            <h1>{{ $ssr['page']['title'] }}</h1>
                            @foreach($ssr['page']['sections'] as $sec)
                                <section>
                                    <h2>{{ $sec['heading'] }}</h2>
                                    @if(!empty($sec['text']))
                                        <p>{{ $sec['text'] }}</p>
                                    @endif
                                    @if(!empty($sec['points']))
                                        <ul>
                                            @foreach($sec['points'] as $pt)
                                                <li>{{ $pt }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </section>
                            @endforeach
                            @if(!empty($ssr['faqs']))
                                <section>
                                    @foreach($ssr['faqs'] as $faq)
                                        <h2>{{ $faq['q'] }}</h2>
                                        <p>{{ $faq['a'] }}</p>
                                    @endforeach
                                </section>
                            @endif
                        </article>
                    @else
                        <h1>{{ $ssr['h1'] ?? 'باندا مصر' }}</h1>
                        <p>{{ $ssr['summary'] ?? '' }}</p>
                        <p><a href="/">العودة إلى متجر باندا مصر</a></p>
                    @endif
                </main>
            </div>
        @endif
    </div>
</body>
</html>
