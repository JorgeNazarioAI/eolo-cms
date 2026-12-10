<?php
namespace App\Apps\EoloWhatsApp;

/**
 * Builds the floating WhatsApp overlay (HTML + CSS + JS) injected into the
 * public page via the body.end hook.
 *
 * Path/device visibility is decided server-side (cache-safe: each URL caches its
 * own copy). The business-hours schedule is decided CLIENT-side, because pages
 * are cached on disk and a server-side time check would freeze the online state
 * in the cached HTML — hours/timezone are static config and cache fine, the
 * browser evaluates "now" against them on each load. Appearance delay, greeting
 * bubble, pre-chat toggle and click tracking are also client-side.
 */
final class WhatsAppRenderer
{
    /** WhatsApp glyph, reused from the original core button. */
    private const SVG = '<svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor">'
        . '<path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.771-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86.174.088.275.073.376-.043.101-.116.433-.506.548-.68.116-.173.231-.144.39-.087.158.058 1.01.477 1.184.564s.289.13.332.202c.045.072.045.419-.1.824z"></path>'
        . '<path d="M12.036 3c-4.956 0-8.993 4.038-8.993 8.995 0 1.93.614 3.725 1.664 5.2l-1.06 3.846 3.974-1.041a8.951 8.951 0 004.415 1.165h.004c4.954 0 8.993-4.037 8.993-8.992.001-4.957-4.038-9.003-9.002-9.003zM12.03 19.141h-.003c-1.577 0-3.111-.427-4.441-1.233l-.318-.19-2.333.611.621-2.256-.209-.333a7.11 7.11 0 01-1.09-3.743c0-3.953 3.221-7.17 7.177-7.17 1.914 0 3.715.746 5.07 2.101a7.115 7.115 0 012.103 5.075c-.001 3.961-3.224 7.183-7.181 7.183z"></path></svg>';

    /**
     * @param array<string,mixed> $cfg sanitized config
     * @param string $trackUrl absolute endpoint to POST a click to
     */
    public static function render(array $cfg, string $trackUrl): string
    {
        $nonce  = function_exists('csp_nonce') ? csp_nonce() : '';
        $n      = $nonce !== '' ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '"' : '';
        $e      = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

        $pos     = $cfg['position'];
        $side    = (int) $cfg['offset_side'];
        $size    = (int) $cfg['icon_size'];
        $color   = $cfg['color'];
        $waUrl   = WhatsAppSettings::waUrl($cfg);
        $prechat = !empty($cfg['prechat_enabled']);
        $greeting = !empty($cfg['greeting_enabled']) && $cfg['greeting_text'] !== '';

        if ($pos === 'left') {
            $anchor = "left:{$side}px; right:auto;";
        } elseif ($pos === 'center') {
            $anchor = "left:50%; transform:translateX(-50%); right:auto;";
        } else {
            $anchor = "right:{$side}px; left:auto;";
        }

        $avatar = $cfg['avatar_url'] !== ''
            ? '<img src="' . $e($cfg['avatar_url']) . '" alt="" style="width:60%;height:60%;border-radius:50%;object-fit:cover;">'
            : self::SVG;

        $label = $cfg['button_text'] !== ''
            ? '<span class="ewa-label">' . $e($cfg['button_text']) . '</span>'
            : '';

        $greetingHtml = $greeting
            ? '<div class="ewa-greeting" id="ewa-greeting"><span>' . $e($cfg['greeting_text'])
              . '</span><button type="button" class="ewa-greeting-x" id="ewa-greeting-x" aria-label="Cerrar">&times;</button></div>'
            : '';

        // Pre-chat card. Status line defaults to ONLINE; JS flips it to offline
        // when the schedule says so (data-* carry the offline copy).
        $agentAvatar = $cfg['agent_avatar'] !== ''
            ? '<img src="' . $e($cfg['agent_avatar']) . '" alt="">'
            : '<div class="ewa-pc-ph">' . self::SVG . '</div>';
        $prechatHtml = $prechat
            ? '<div class="ewa-prechat" id="ewa-prechat" hidden>'
              . '<div class="ewa-pc-head">'
              . '<div class="ewa-pc-av">' . $agentAvatar . '</div>'
              . '<div class="ewa-pc-meta"><strong>' . $e($cfg['agent_name']) . '</strong>'
              . '<span class="ewa-pc-status"><i class="ewa-dot ewa-dot-on" id="ewa-dot"></i>'
              . '<span id="ewa-status">' . $e($cfg['agent_role']) . '</span></span></div>'
              . '<button type="button" class="ewa-pc-x" id="ewa-pc-x" aria-label="Cerrar">&times;</button>'
              . '</div>'
              . '<div class="ewa-pc-body"><p>' . $e($cfg['message']) . '</p></div>'
              . '<a class="ewa-pc-cta" id="ewa-pc-cta" href="' . $e($waUrl) . '" target="_blank" rel="noopener noreferrer">'
              . self::SVG . ' Abrir WhatsApp</a>'
              . '</div>'
            : '';

        $href = $prechat ? '#' : $e($waUrl);
        $btn = '<a class="ewa-btn" id="ewa-btn" href="' . $href . '" data-wa="' . $e($waUrl) . '"'
             . ($prechat ? '' : ' target="_blank" rel="noopener noreferrer"')
             . ' title="WhatsApp">' . $label
             . '<span class="ewa-icon">' . $avatar . '</span></a>';

        $css = self::css($n, $pos, $anchor, (int) $cfg['offset_bottom'], $size, $color, !empty($cfg['pulse']), $cfg);
        $js  = self::js($n, $cfg, $trackUrl, $prechat, $greeting);

        return '<div class="ewa-wrap" id="ewa-wrap" data-pos="' . $e($pos) . '">'
             . $greetingHtml . $prechatHtml . $btn . '</div>' . $css . $js;
    }

    private static function css(string $n, string $pos, string $anchor, int $bottom, int $size, string $color, bool $pulse, array $cfg): string
    {
        $pulseCss = $pulse
            ? ".ewa-icon::after{content:'';position:absolute;inset:0;border-radius:50%;background:{$color};opacity:.6;z-index:-1;animation:ewa-pulse 2s infinite;}"
              . "@keyframes ewa-pulse{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.6);opacity:0}}"
            : '';

        $desktopHide = empty($cfg['show_desktop']) ? '@media(min-width:769px){.ewa-wrap{display:none!important}}' : '';
        $mobileHide  = empty($cfg['show_mobile'])  ? '@media(max-width:768px){.ewa-wrap{display:none!important}}' : '';
        $reverse     = $pos === 'left' ? '.ewa-btn{flex-direction:row-reverse}' : '';

        return "<style{$n}>"
            . ".ewa-wrap{position:fixed;bottom:max({$bottom}px,env(safe-area-inset-bottom));{$anchor}z-index:9999;max-width:calc(100vw - 24px);font-family:system-ui,-apple-system,sans-serif;}"
            . ".ewa-btn{display:flex;align-items:center;gap:14px;text-decoration:none;opacity:0;pointer-events:none;transition:transform .25s ease,opacity .3s ease;}"
            . ".ewa-btn.ewa-show{opacity:1;pointer-events:auto;}"
            . ".ewa-btn:hover{transform:translateY(-4px) scale(1.04);}"
            . $reverse
            . ".ewa-label{background:#fff;color:#1c2234;padding:8px 16px;border-radius:20px;font-size:14px;font-weight:600;box-shadow:0 4px 15px rgba(0,0,0,.12);white-space:nowrap;}"
            . ".ewa-icon{width:{$size}px;height:{$size}px;background:{$color};color:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 10px 25px rgba(0,0,0,.25);position:relative;flex-shrink:0;}"
            . $pulseCss
            . ".ewa-greeting{position:absolute;bottom:" . ($size + 14) . "px;right:0;background:#fff;color:#1c2234;padding:12px 34px 12px 16px;border-radius:14px;box-shadow:0 8px 24px rgba(0,0,0,.16);font-size:14px;max-width:240px;opacity:0;transform:translateY(8px);pointer-events:none;transition:.3s;}"
            . ".ewa-greeting.ewa-show{opacity:1;transform:translateY(0);pointer-events:auto;}"
            . ".ewa-greeting-x{position:absolute;top:6px;right:8px;border:0;background:none;font-size:18px;line-height:1;cursor:pointer;color:#9aa3b2;}"
            . ".ewa-prechat{position:absolute;bottom:" . ($size + 14) . "px;right:0;width:300px;max-width:78vw;background:#fff;border-radius:16px;box-shadow:0 16px 40px rgba(0,0,0,.22);overflow:hidden;opacity:0;transform:translateY(10px) scale(.96);pointer-events:none;transition:.25s;}"
            . ".ewa-prechat.ewa-show{opacity:1;transform:translateY(0) scale(1);pointer-events:auto;}"
            . ".ewa-pc-head{display:flex;align-items:center;gap:10px;padding:14px;background:{$color};color:#fff;}"
            . ".ewa-pc-av img,.ewa-pc-ph{width:42px;height:42px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;object-fit:cover;}"
            . ".ewa-pc-ph svg{width:26px;height:26px;}"
            . ".ewa-pc-meta{display:flex;flex-direction:column;line-height:1.3;}.ewa-pc-meta strong{font-size:14px;}"
            . ".ewa-pc-status{font-size:11.5px;opacity:.95;display:flex;align-items:center;gap:5px;}"
            . ".ewa-dot{width:8px;height:8px;border-radius:50%;display:inline-block;}.ewa-dot-on{background:#7CFC9B;}.ewa-dot-off{background:#ffce54;}"
            . ".ewa-pc-x{margin-left:auto;border:0;background:none;color:#fff;font-size:20px;line-height:1;cursor:pointer;opacity:.9;}"
            . ".ewa-pc-body{padding:16px 14px;}.ewa-pc-body p{margin:0;font-size:14px;color:#3a4150;background:#f1f3f6;padding:10px 12px;border-radius:10px;}"
            . ".ewa-pc-cta{display:flex;align-items:center;justify-content:center;gap:8px;margin:0 14px 16px;padding:11px;background:{$color};color:#fff;text-decoration:none;border-radius:10px;font-weight:600;font-size:14px;}"
            . ".ewa-pc-cta svg{width:20px;height:20px;}"
            . $desktopHide . $mobileHide
            . "@media(max-width:768px){.ewa-wrap{bottom:calc(84px + env(safe-area-inset-bottom));}.ewa-label{display:none;}.ewa-icon{width:" . max(48, $size - 10) . "px;height:" . max(48, $size - 10) . "px;}.ewa-btn,.ewa-pc-cta,.ewa-greeting-x,.ewa-pc-x{min-height:44px;}}"
            . "@media(prefers-reduced-motion:reduce){.ewa-btn,.ewa-greeting,.ewa-prechat,.ewa-icon::after{animation:none!important;transition:none!important;}}"
            . "</style>";
    }

    private static function js(string $n, array $cfg, string $trackUrl, bool $prechat, bool $greeting): string
    {
        $appearMs = ((int) $cfg['appearance_delay']) * 1000;
        $greetMs  = ((int) $cfg['greeting_delay']) * 1000;
        $track    = json_encode($trackUrl);

        // Schedule payload for client-side evaluation.
        $sched = json_encode([
            'on'      => !empty($cfg['schedule_enabled']),
            'tz'      => $cfg['timezone'],
            'hours'   => $cfg['hours'],
            'hide'    => !empty($cfg['offline_hide']),
            'msg'     => $cfg['offline_message'],
        ]);

        return "<script{$n}>(function(){"
            . "var wrap=document.getElementById('ewa-wrap');if(!wrap)return;"
            . "var btn=document.getElementById('ewa-btn');"
            . "var pc=document.getElementById('ewa-prechat');"
            . "var greet=document.getElementById('ewa-greeting');"
            . "var S={$sched};"
            // ── Client-side schedule: figure out current day/time in the
            //    business timezone and test against the configured ranges.
            . "function online(){if(!S.on)return true;try{"
            . "var f=new Intl.DateTimeFormat('en-US',{timeZone:S.tz,weekday:'short',hour:'2-digit',minute:'2-digit',hour12:false});"
            . "var p={};f.formatToParts(new Date()).forEach(function(x){p[x.type]=x.value;});"
            . "var map={Mon:'mon',Tue:'tue',Wed:'wed',Thu:'thu',Fri:'fri',Sat:'sat',Sun:'sun'};"
            . "var day=map[p.weekday];var mins=(+p.hour)*60+(+p.minute);"
            . "var ranges=(S.hours&&S.hours[day])||[];"
            . "for(var i=0;i<ranges.length;i++){var pr=String(ranges[i]).split('-');"
            . "var a=pr[0].split(':'),b=pr[1].split(':');var f1=(+a[0])*60+(+a[1]),t1=(+b[0])*60+(+b[1]);"
            . "if(t1>f1){if(mins>=f1&&mins<t1)return true;}else{if(mins>=f1||mins<t1)return true;}}"
            . "return false;}catch(e){return true;}}"
            . "var isOn=online();"
            // Offline handling: hide entirely, or flip the pre-chat status.
            . "if(!isOn){if(S.hide){wrap.style.display='none';return;}"
            . "var dot=document.getElementById('ewa-dot');var st=document.getElementById('ewa-status');"
            . "if(dot){dot.classList.remove('ewa-dot-on');dot.classList.add('ewa-dot-off');}"
            . "if(st){st.textContent=S.msg;}}"
            // ── Appearance ──
            . "function show(){btn.classList.add('ewa-show');}"
            . ($appearMs > 0 ? "setTimeout(show,{$appearMs});" : "show();")
            . ($greeting ? "if(greet){setTimeout(function(){greet.classList.add('ewa-show');},{$greetMs});var gx=document.getElementById('ewa-greeting-x');if(gx)gx.addEventListener('click',function(e){e.stopPropagation();greet.classList.remove('ewa-show');});}" : "")
            . "function track(){try{navigator.sendBeacon({$track}, new Blob([],{type:'text/plain'}));}catch(e){fetch({$track},{method:'POST',keepalive:true});}}"
            . ($prechat
                ? "btn.addEventListener('click',function(e){e.preventDefault();if(greet)greet.classList.remove('ewa-show');pc.hidden=false;requestAnimationFrame(function(){pc.classList.toggle('ewa-show');});});"
                  . "var px=document.getElementById('ewa-pc-x');if(px)px.addEventListener('click',function(){pc.classList.remove('ewa-show');});"
                  . "var cta=document.getElementById('ewa-pc-cta');if(cta)cta.addEventListener('click',track);"
                : "btn.addEventListener('click',track);")
            . "})();</script>";
    }
}
