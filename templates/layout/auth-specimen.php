<?php
/**
 * Left panel of the auth screens: a crawled page's markup with audit notes in
 * the margin, i.e. what the app actually does. Decorative: hidden from screen readers.
 */
?>
<section class="auth-specimen" aria-hidden="true">
    <p class="shell-brand">Audit<small>withGufran</small></p>
    <div class="mt-16">
        <h1>Every page, read like a proof.</h1>
        <p class="lede">Sitemaps in, findings out: headings, meta tags, indexing, schema and stray staging links, checked on every URL.</p>
    </div>

    <div class="specimen mt-12">
<pre><span class="t">&lt;head&gt;</span>
  <span class="t">&lt;title&gt;</span>Running Shoes | Acme<span class="t">&lt;/title&gt;</span>
  <span class="hl"><span class="t">&lt;meta</span> <span class="a">name</span>=<span class="v">"description"</span></span>
        <span class="a">content</span>=<span class="v">"Shop 240 styles of r…"</span><span class="t">&gt;</span>
  <span class="hl"><span class="t">&lt;meta</span> <span class="a">name</span>=<span class="v">"robots"</span> <span class="a">content</span>=<span class="v">"noindex"</span><span class="t">&gt;</span></span>
<span class="t">&lt;/head&gt;</span>
<span class="t">&lt;body&gt;</span>
  <span class="t">&lt;h1&gt;</span>Running shoes<span class="t">&lt;/h1&gt;</span>
  <span class="t">&lt;p&gt;</span><span class="hl">Lorem ipsum dolor sit</span>…<span class="t">&lt;/p&gt;</span>
  <span class="t">&lt;a</span> <span class="a">href</span>=<span class="v">"<span class="hl">staging.acme.dev</span>/sale"</span><span class="t">&gt;</span></pre>
        <div class="notes">
            <p class="note pass"><b>PASS</b><span>One H1, matches the title</span></p>
            <p class="note warn"><b>WARN</b><span>Meta description is 182 characters (max 160)</span></p>
            <p class="note fail"><b>FAIL</b><span>Page is set to noindex</span></p>
            <p class="note fail"><b>FAIL</b><span>Placeholder text found</span></p>
            <p class="note warn"><b>WARN</b><span>Links to a staging host</span></p>
        </div>
    </div>
    <p class="auth-checks">H1 · META · NOINDEX · FAQ SCHEMA · LOREM IPSUM · STAGING URLS · KEYWORDS</p>
</section>
