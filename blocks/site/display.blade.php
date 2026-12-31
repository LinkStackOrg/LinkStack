@once
<style>
.site-card{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.25rem 1rem;padding:1.125rem 0;border-top:1px solid var(--site-line,currentColor);color:var(--site-fg,inherit);text-align:left;text-decoration:none}
.site-card>*{pointer-events:none}
.site-card-title{font:700 1.5rem/1.2 var(--site-display,inherit);letter-spacing:-.02em;transition:color .2s}
.site-card-arrow{font-size:1.25rem;transition:transform .2s,color .2s}
.site-card-soon{align-self:center;color:var(--site-muted,inherit);font:400 .875rem/1.4 var(--site-mono,inherit)}
.site-card-summary{grid-column:1/-1;color:var(--site-muted,inherit);max-width:28rem}
a.site-card:hover .site-card-title,a.site-card:hover .site-card-arrow{color:var(--site-accent,inherit)}
.site-card:hover .site-card-arrow{transform:translateX(4px)}
@media (prefers-reduced-motion:reduce){.site-card *{transition:none!important;transform:none!important}}
</style>
@endonce
@if(!empty($link->soon))
<div class="site-card">
    <span class="site-card-title">{{ $link->title }}</span>
    <span class="site-card-soon">coming soon</span>
    @if(!empty($link->summary))<span class="site-card-summary">{{ $link->summary }}</span>@endif
</div>
@else
<a id="{{ $link->id }}" class="site-card button-click" href="{{ $link->link }}" rel="noopener" @if(\App\Models\UserData::getData($link->user_id, 'links-new-tab') != false)target="_blank"@endif>
    <span class="site-card-title">{{ $link->title }}</span>
    <span class="site-card-arrow" aria-hidden="true">&rarr;</span>
    @if(!empty($link->summary))<span class="site-card-summary">{{ $link->summary }}</span>@endif
</a>
@endif
