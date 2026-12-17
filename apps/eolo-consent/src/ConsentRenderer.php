<?php
namespace App\Apps\EoloConsent;

/**
 * Builds the cookie-consent overlay (banner + preferences accordion) and the
 * client-side logic that conditionally injects the analytics / marketing
 * tracking snippets — only after the visitor opts in.
 *
 * Design notes
 * ------------
 *  • Persistence is client-side (localStorage key "eolo_consent"). The banner
 *    is suppressed on future visits once a choice is stored; bumping the
 *    VERSION constant re-prompts everyone (use when the cookie policy changes).
 *  • Scripts are NEVER in the initial HTML. The pasted snippets are passed to
 *    JS as strings and only materialised into <script> nodes when their
 *    category is consented. So an incognito first load ships zero trackers.
 *  • Inline scripts use the nonce of this page. External scripts are subject
 *    to the CSP source list.
 */
final class ConsentRenderer
{
    /** Bump to invalidate all stored consents (e.g. policy change). */
    public const VERSION = 1;

    /**
     * @param array<string,mixed> $cfg sanitized config
     */
    public static function render(array $cfg): string
    {
        $nonce = function_exists('csp_nonce') ? csp_nonce() : '';
        $n     = $nonce !== '' ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '"' : '';
        $e     = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

        $accent  = $cfg['accent_color'];
        $btnText = $cfg['btn_text_color'];
        $title   = $cfg['title_color'];
        $text    = $cfg['text_color'];
        $bg      = ConsentSettings::hexToRgba($cfg['bg_color'], (int) $cfg['bg_opacity']);
        $border  = ConsentSettings::hexToRgba($cfg['border_color'], (int) $cfg['border_opacity']);
        $pos     = $cfg['position'];

        $jsCfg = json_encode([
            'version'   => self::VERSION,
            'analytics' => $cfg['analytics_scripts'],
            'marketing' => $cfg['marketing_scripts'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);

        // Optional privacy-policy link in the message footer.
        $policy = '';
        if ($cfg['policy_url'] !== '') {
            $policy = '<a href="' . $e($cfg['policy_url']) . '" class="eoc-policy" target="_blank" rel="noopener">'
                . $e($cfg['policy_label']) . '</a>';
        }

        // ── CSS ──────────────────────────────────────────────────────────
        // Positioning is driven entirely by a single class on the root so the
        // variants can't conflict (the old left/right inline mix could leave a
        // stale side set). Width is one variable; "full" overrides it to a bar.
        $posClass = 'eoc-pos-' . $pos;
        $css = <<<CSS
.eoc-root{position:fixed;bottom:calc(24px + env(safe-area-inset-bottom));z-index:99999;width:min(420px,calc(100vw - 40px));font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--eoc-accent:{$accent};--eoc-btn-text:{$btnText};--eoc-bg:{$bg};--eoc-border:{$border};--eoc-title:{$title};--eoc-text:{$text};color:var(--eoc-title);}
.eoc-root.eoc-pos-right{right:24px;left:auto;}
.eoc-root.eoc-pos-left{left:24px;right:auto;}
.eoc-root.eoc-pos-center{left:50%;right:auto;transform:translateX(-50%);}
.eoc-root.eoc-pos-full{left:24px;right:24px;width:auto;max-width:1180px;margin:0 auto;}
.eoc-root [hidden],.eoc-root[hidden]{display:none!important;}
.eoc-manage{position:fixed;left:12px;bottom:12px;z-index:99998;min-height:44px;padding:10px 14px;border:1px solid #555;border-radius:8px;background:#11131f;color:#fff;font:600 13px system-ui;cursor:pointer;}
body:has(.eoc-root:not([hidden])) .ewa-wrap{visibility:hidden;}
.eoc-banner{background:var(--eoc-bg);backdrop-filter:blur(20px) saturate(150%);-webkit-backdrop-filter:blur(20px) saturate(150%);border:1px solid var(--eoc-border);border-radius:16px;box-shadow:0 16px 48px rgba(0,0,0,.42),0 2px 8px rgba(0,0,0,.3);padding:20px 22px;max-height:calc(100dvh - 48px - env(safe-area-inset-bottom));overflow:auto;animation:eoc-in .35s cubic-bezier(.2,.8,.2,1);}
@keyframes eoc-in{from{opacity:0;transform:translateY(14px);}to{opacity:1;transform:none;}}
.eoc-title{font-size:16px;font-weight:700;margin:0 0 7px;letter-spacing:-.01em;color:var(--eoc-title);}
.eoc-msg{font-size:13px;line-height:1.55;color:var(--eoc-text);margin:0;}
.eoc-policy{color:var(--eoc-accent);text-decoration:none;font-weight:600;margin-left:4px;filter:brightness(1.25);}
.eoc-policy:hover{text-decoration:underline;}
.eoc-actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:16px;}
.eoc-btn{flex:1 1 auto;min-width:128px;min-height:44px;cursor:pointer;border:0;border-radius:10px;padding:10px 16px;font-size:13px;font-weight:600;line-height:1.2;transition:transform .12s ease,filter .12s ease,background .15s ease;}
.eoc-btn:hover{filter:brightness(1.08);}
.eoc-btn:active{transform:scale(.97);}
.eoc-btn--accept{background:var(--eoc-accent);color:var(--eoc-btn-text);box-shadow:0 4px 14px -4px var(--eoc-accent);}
.eoc-btn--reject{background:var(--eoc-border);color:var(--eoc-title);}
.eoc-btn--reject:hover{filter:brightness(1.25);}
.eoc-btn--ghost{background:transparent;color:var(--eoc-text);border:1px solid var(--eoc-border);}
.eoc-btn--ghost:hover{color:var(--eoc-title);filter:none;background:var(--eoc-border);}
.eoc-prefs{margin:14px 0 0;border-top:1px solid var(--eoc-border);padding-top:6px;}
.eoc-cat{padding:11px 0;border-bottom:1px solid var(--eoc-border);}
.eoc-cat:last-child{border-bottom:0;}
.eoc-cat__head{display:flex;align-items:center;justify-content:space-between;gap:12px;}
.eoc-cat__name{font-size:13.5px;font-weight:600;color:var(--eoc-title);}
.eoc-cat__desc{font-size:12px;color:var(--eoc-text);opacity:.85;line-height:1.5;margin:5px 0 0;}
.eoc-sw{position:relative;width:44px;height:44px;flex:0 0 auto;cursor:pointer;}
.eoc-sw input{opacity:0;position:absolute;inset:0;width:100%;height:100%;margin:0;}
.eoc-sw__track{position:absolute;inset:10px 1px;background:var(--eoc-border);border-radius:24px;transition:background .2s;cursor:pointer;}
.eoc-root :focus-visible,.eoc-sw input:focus-visible + .eoc-sw__track{outline:2px solid var(--eoc-title);outline-offset:3px;}
.eoc-sw__track::before{content:"";position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.3);}
.eoc-sw input:checked + .eoc-sw__track{background:var(--eoc-accent);}
.eoc-sw input:checked + .eoc-sw__track::before{transform:translateX(18px);}
.eoc-sw input:disabled + .eoc-sw__track{opacity:.5;cursor:not-allowed;}
/* Full-width bottom bar: lay message and actions side by side on wide screens. */
.eoc-root.eoc-pos-full .eoc-banner{display:flex;align-items:center;gap:28px;flex-wrap:wrap;padding:18px 26px;}
.eoc-root.eoc-pos-full .eoc-copy{flex:1 1 380px;min-width:0;}
.eoc-root.eoc-pos-full .eoc-actions{margin-top:0;flex:0 0 auto;flex-wrap:nowrap;}
.eoc-root.eoc-pos-full .eoc-btn{flex:0 0 auto;}
.eoc-root.eoc-pos-full .eoc-prefs{flex:1 1 100%;margin-top:0;}
@media (max-width:680px){
  .eoc-root,.eoc-root.eoc-pos-full{left:12px!important;right:12px!important;bottom:calc(12px + env(safe-area-inset-bottom));width:auto!important;max-width:none;transform:none!important;margin:0;}
  .eoc-root.eoc-pos-full .eoc-banner{flex-direction:column;align-items:stretch;gap:14px;}
  .eoc-root.eoc-pos-full .eoc-actions{flex-wrap:wrap;}
  .eoc-btn{flex:1 1 100%;}
}
@media (prefers-reduced-motion: reduce){.eoc-banner,.eoc-btn,.eoc-sw__track,.eoc-sw__track::before{animation:none!important;transition:none!important;}}
CSS;

        // ── HTML ─────────────────────────────────────────────────────────
        $html = '<button type="button" id="eoc-manage" class="eoc-manage" hidden>Configurar cookies</button>'
            . '<div class="eoc-root ' . $posClass . '" id="eoc-root" role="region" aria-label="Consentimiento de cookies">'
            . '<div class="eoc-banner">'
            . '<div class="eoc-copy">'
            . '<p class="eoc-title">' . $e($cfg['title']) . '</p>'
            . '<p class="eoc-msg">' . $e($cfg['message']) . $policy . '</p>'
            . '</div>'
            . '<div class="eoc-actions">'
            .   '<button type="button" class="eoc-btn eoc-btn--accept" id="eoc-accept">' . $e($cfg['accept_label']) . '</button>'
            .   '<button type="button" class="eoc-btn eoc-btn--reject" id="eoc-reject">' . $e($cfg['reject_label']) . '</button>'
            .   '<button type="button" class="eoc-btn eoc-btn--ghost" id="eoc-config" aria-controls="eoc-prefs" aria-expanded="false">' . $e($cfg['settings_label']) . '</button>'
            . '</div>'
            . '<div class="eoc-prefs" id="eoc-prefs" hidden>'
            .   self::category('necessary', 'Necesarias', $cfg['cat_necessary_desc'], true, true, $e)
            .   self::category('analytics', 'Analíticas', $cfg['cat_analytics_desc'], false, false, $e)
            .   self::category('marketing', 'Marketing', $cfg['cat_marketing_desc'], false, false, $e)
            .   '<button type="button" class="eoc-btn eoc-btn--accept" id="eoc-save">' . $e($cfg['save_label']) . '</button>'
            . '</div>'
            . '</div></div>';

        // ── JS ───────────────────────────────────────────────────────────
        $js = <<<JS
(function(){
  var CFG = {$jsCfg};
  var KEY = "eolo_consent";
  var root = document.getElementById("eoc-root");
  var nonce = document.currentScript.nonce;
  var loaded = new Set();
  if(!root) return;

  function read(){
    try{ var s = JSON.parse(localStorage.getItem(KEY)||"null");
      if(s && s.v === CFG.version) return s; }catch(e){}
    return null;
  }
  function store(prefs){
    try{ localStorage.setItem(KEY, JSON.stringify({v:CFG.version, analytics:!!prefs.analytics, marketing:!!prefs.marketing})); }catch(e){}
  }
  function hide(){
    var wasFocused = root.contains(document.activeElement);
    root.hidden = true;
    var main = wasFocused && document.querySelector("main");
    if(main){
      if(!main.hasAttribute("tabindex")) main.tabIndex = -1;
      main.focus({preventScroll:true});
    }
  }
  // Parse in an inert template so images and noscript beacons never load.
  function runSnippet(htmlStr){
    if(!htmlStr) return;
    var tpl = document.createElement("template");
    tpl.innerHTML = htmlStr;
    tpl.content.querySelectorAll("script").forEach(function(old){
      var source = old.getAttribute("src");
      var key = source === null ? "inline:" + old.textContent.trim() : "src:" + old.src;
      if(loaded.has(key)) return;
      loaded.add(key);
      var s = document.createElement("script");
      ["type", "src", "async", "defer", "crossorigin", "integrity", "referrerpolicy", "nomodule"].forEach(function(name){
        if(old.hasAttribute(name)) s.setAttribute(name, old.getAttribute(name));
      });
      if(source === null){
        s.nonce = nonce;
        s.text = old.textContent;
      }
      document.head.appendChild(s);
    });
  }
  function apply(prefs){
    if(prefs.analytics === true) runSnippet(CFG.analytics);
    if(prefs.marketing === true) runSnippet(CFG.marketing);
  }

  var saved = read();
  var prefs   = document.getElementById("eoc-prefs");
  var saveBtn = document.getElementById("eoc-save");
  var manage = document.getElementById("eoc-manage");
  var language = (document.documentElement.lang || "es").slice(0,2).toLowerCase();
  var words = {
    es:{manage:"Configurar cookies",region:"Consentimiento de cookies",necessary:"Necesarias",analytics:"Analíticas",marketing:"Marketing"},
    en:{manage:"Cookie settings",region:"Cookie consent",necessary:"Necessary",analytics:"Analytics",marketing:"Marketing"},
    pt:{manage:"Preferências de cookies",region:"Consentimento de cookies",necessary:"Necessários",analytics:"Análise",marketing:"Marketing"}
  }[language] || {manage:"Configurar cookies",region:"Consentimiento de cookies",necessary:"Necesarias",analytics:"Analíticas",marketing:"Marketing"};
  manage.textContent = words.manage;
  root.setAttribute("aria-label", words.region);
  ["necessary","analytics","marketing"].forEach(function(key){
    var label=document.getElementById("eoc-name-"+key);
    if(label) label.textContent=words[key];
  });
  manage.hidden = !saved;
  function updateVendors(p){
    try{if(typeof window.gtag === "function") window.gtag("consent","update",{analytics_storage:p.analytics?"granted":"denied",ad_storage:p.marketing?"granted":"denied",ad_user_data:p.marketing?"granted":"denied",ad_personalization:p.marketing?"granted":"denied"});}catch(e){}
    try{if(typeof window.fbq === "function") window.fbq("consent",p.marketing?"grant":"revoke");}catch(e){}
  }
  if(saved){ apply(saved); }
  manage.addEventListener("click", function(){
    root.hidden = false;
    prefs.hidden = false;
    document.getElementById("eoc-config").setAttribute("aria-expanded","true");
    var current = read() || {};
    document.getElementById("eoc-cat-analytics").checked = !!current.analytics;
    document.getElementById("eoc-cat-marketing").checked = !!current.marketing;
    saveBtn.focus();
  });
  document.getElementById("eoc-config").addEventListener("click", function(){
    prefs.hidden = !prefs.hidden;
    this.setAttribute("aria-expanded", String(!prefs.hidden));
  });
  function commit(p){
    store(p);
    updateVendors(p);
    apply(p);
    hide();
    manage.hidden = false;
    manage.focus();
  }
  document.getElementById("eoc-accept").addEventListener("click", function(){ commit({analytics:true, marketing:true}); });
  document.getElementById("eoc-reject").addEventListener("click", function(){ commit({analytics:false, marketing:false}); });
  saveBtn.addEventListener("click", function(){
    commit({
      analytics: document.getElementById("eoc-cat-analytics").checked,
      marketing: document.getElementById("eoc-cat-marketing").checked
    });
  });
  if(saved){ hide(); }
})();
JS;

        return "<style{$n}>{$css}</style>\n{$html}\n<script{$n}>{$js}</script>";
    }

    /** One accordion row with an iOS-style toggle. */
    private static function category(string $key, string $name, string $desc, bool $on, bool $locked, callable $e): string
    {
        $checked  = $on ? ' checked' : '';
        $disabled = $locked ? ' disabled' : '';
        return '<div class="eoc-cat">'
            . '<div class="eoc-cat__head">'
            .   '<span class="eoc-cat__name" id="eoc-name-' . $key . '">' . $e($name) . '</span>'
            .   '<label class="eoc-sw"><input type="checkbox" id="eoc-cat-' . $key . '" aria-labelledby="eoc-name-' . $key . '" aria-describedby="eoc-desc-' . $key . '"' . $checked . $disabled . '>'
            .     '<span class="eoc-sw__track"></span></label>'
            . '</div>'
            . '<p class="eoc-cat__desc" id="eoc-desc-' . $key . '">' . $e($desc) . '</p>'
            . '</div>';
    }

}
