<?php
/*
 * PJMC NEW OFFER VIDEO - PHASE 3
 *
 * Include this once in student/dashboard.php, preferably just before </body>:
 *
 * require_once __DIR__ . '/video_offer_widget.php';
 *
 * This module intentionally uses unique IDs/classes and does not reuse
 * the existing offerModal system.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['student_id'])) {
    return;
}
?>

<div id="pjmcVideoOfferOverlay" class="pjmc-vo-overlay" aria-hidden="true">
    <div class="pjmc-vo-card" role="dialog" aria-modal="true" aria-labelledby="pjmcVoTitle">

        <button type="button"
                id="pjmcVoClose"
                class="pjmc-vo-close"
                aria-label="Close offer">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div id="pjmcVoPosterScreen">
            <div class="pjmc-vo-ribbon">
                ✨ NEW Video
            </div>

            <img id="pjmcVoPoster"
                 class="pjmc-vo-poster"
                 src=""
                 alt="Offer Poster">

            <div class="pjmc-vo-content">
                <div id="pjmcVoTitle" class="pjmc-vo-title"></div>
                <div id="pjmcVoDescription" class="pjmc-vo-description"></div>

                <button type="button" id="pjmcVoOk" class="pjmc-vo-ok">
                    विडिओ देखें <i class="fa-solid fa-arrow-right"></i>
                </button>
            </div>
        </div>

        <div id="pjmcVoVideoScreen" class="pjmc-vo-video-screen" hidden>
            <div id="pjmcVoCountdown" class="pjmc-vo-countdown">
                Video 2 सेकंड में शुरू होगा…
            </div>

            <div class="pjmc-vo-player-wrap">
                <video id="pjmcVoVideo"
                       class="pjmc-vo-video"
                       playsinline
                       preload="metadata"
                       controls
                       controlsList="nodownload"
                       disablePictureInPicture
                       webkit-playsinline
                       oncontextmenu="return false;"></video>

                <button type="button"
                        id="pjmcVoPlayFallback"
                        class="pjmc-vo-play-fallback"
                        hidden>
                    <i class="fa-solid fa-play"></i>
                    Play Video
                </button>
            </div>

            <div class="pjmc-vo-footer">
                <span>🎓 Pawan Jha Mathematics Classes</span>
                <button type="button" id="pjmcVoDone" class="pjmc-vo-done">
                    बंद करें
                </button>
            </div>
        </div>
    </div>
</div>

<style>
.pjmc-vo-overlay{
    position:fixed;
    inset:0;
    z-index:10090;
    display:none;
    align-items:center;
    justify-content:center;
    padding:16px;
    background:rgba(2,6,23,.72);
    backdrop-filter:blur(9px);
}
.pjmc-vo-overlay.show{display:flex}
.pjmc-vo-card{
    position:relative;
    width:min(620px,100%);
    max-height:92vh;
    overflow:auto;
    border:1px solid rgba(255,255,255,.12);
    border-radius:28px;
    background:linear-gradient(145deg,#0f172a,#172033);
    color:#fff;
    box-shadow:0 30px 90px rgba(0,0,0,.45);
}
.pjmc-vo-close{
    position:absolute;
    top:12px;
    right:12px;
    z-index:4;
    width:40px;
    height:40px;
    border:0;
    border-radius:50%;
    background:rgba(0,0,0,.42);
    color:#fff;
    font-size:18px;
}
.pjmc-vo-poster{
    display:block;
    width:100%;
    max-height:60vh;
    object-fit:cover;
    background:#020617;
}
.pjmc-vo-ribbon{
    position:absolute;
    top:16px;
    left:16px;
    z-index:2;
    padding:7px 12px;
    border-radius:999px;
    background:rgba(37,99,235,.95);
    font-size:11px;
    font-weight:900;
    letter-spacing:.6px;
}
.pjmc-vo-content{padding:20px}
.pjmc-vo-title{
    font-size:clamp(20px,5vw,30px);
    font-weight:900;
    line-height:1.15;
}
.pjmc-vo-description{
    margin-top:8px;
    color:#cbd5e1;
    font-size:14px;
    line-height:1.55;
    white-space:pre-line;
}
.pjmc-vo-ok{
    width:100%;
    margin-top:18px;
    min-height:52px;
    border:0;
    border-radius:16px;
    background:linear-gradient(135deg,#2563eb,#4f46e5);
    color:#fff;
    font-weight:900;
    font-size:15px;
    box-shadow:0 12px 25px rgba(37,99,235,.27);
}
.pjmc-vo-video-screen{padding:14px}
.pjmc-vo-countdown{
    padding:10px 12px;
    margin-bottom:10px;
    text-align:center;
    border-radius:12px;
    background:rgba(255,255,255,.06);
    color:#cbd5e1;
    font-size:13px;
    font-weight:700;
}
.pjmc-vo-player-wrap{
    position:relative;
    border-radius:18px;
    overflow:hidden;
    background:#000;
}
.pjmc-vo-video{
    display:block;
    width:100%;
    max-height:74vh;
    background:#000;
}
.pjmc-vo-play-fallback{
    position:absolute;
    left:50%;
    top:50%;
    transform:translate(-50%,-50%);
    border:0;
    border-radius:999px;
    padding:13px 18px;
    background:#fff;
    color:#111827;
    font-weight:900;
}
.pjmc-vo-footer{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    padding:12px 2px 0;
    color:#94a3b8;
    font-size:11px;
}
.pjmc-vo-done{
    border:1px solid rgba(255,255,255,.14);
    border-radius:12px;
    padding:8px 12px;
    background:rgba(255,255,255,.06);
    color:#fff;
    font-weight:700;
}
@media(max-width:600px){
    .pjmc-vo-overlay{padding:0}
    .pjmc-vo-card{
        width:100%;
        max-height:100vh;
        border-radius:0;
    }
    .pjmc-vo-poster{max-height:58vh}
    .pjmc-vo-content{padding:18px}
}
</style>

<script>
(function(){
    'use strict';

    const apiUrl = 'video_offer_api.php';
    const overlay = document.getElementById('pjmcVideoOfferOverlay');
    const posterScreen = document.getElementById('pjmcVoPosterScreen');
    const videoScreen = document.getElementById('pjmcVoVideoScreen');
    const poster = document.getElementById('pjmcVoPoster');
    const title = document.getElementById('pjmcVoTitle');
    const description = document.getElementById('pjmcVoDescription');
    const okBtn = document.getElementById('pjmcVoOk');
    const closeBtn = document.getElementById('pjmcVoClose');
    const doneBtn = document.getElementById('pjmcVoDone');
    const video = document.getElementById('pjmcVoVideo');
    const countdown = document.getElementById('pjmcVoCountdown');
    const playFallback = document.getElementById('pjmcVoPlayFallback');

    let currentOffer = null;
    let delayTimer = null;
    let videoStartTimer = null;
    let countdownTimer = null;

    if(!overlay || !okBtn || !video) return;

    function postAction(action){
        if(!currentOffer) return;

        const body = new URLSearchParams();
        body.set('action', action);
        body.set('offer_id', String(currentOffer.id));

        fetch(apiUrl,{
            method:'POST',
            headers:{
                'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With':'XMLHttpRequest'
            },
            body:body.toString(),
            credentials:'same-origin'
        }).catch(function(){});
    }

    function showOverlay(){
        overlay.classList.add('show');
        overlay.setAttribute('aria-hidden','false');
    }

    function hideOverlay(){
        clearTimeout(delayTimer);
        clearTimeout(videoStartTimer);
        clearInterval(countdownTimer);

        try{ video.pause(); }catch(e){}

        video.removeAttribute('src');
        video.load();

        posterScreen.hidden = false;
        videoScreen.hidden = true;
        playFallback.hidden = true;
        overlay.classList.remove('show');
        overlay.setAttribute('aria-hidden','true');

        currentOffer = null;
    }

    function startVideoAfterTwoSeconds(){
        videoScreen.hidden = false;
        posterScreen.hidden = true;
        playFallback.hidden = true;

        /*
         * Direct public media URL is intentional for InfinityFree reliability.
         * A random server-generated filename makes guessing harder, while
         * browser download UI is disabled below.
         */
        const mediaUrl = currentOffer.video_url +
            (currentOffer.video_url.includes('?') ? '&' : '?') +
            'v=' + Date.now();

        video.src = mediaUrl;
        video.poster = currentOffer.poster_url;
        video.load();

        let seconds = 2;
        countdown.textContent = 'Video ' + seconds + ' सेकंड में शुरू होगा…';

        countdownTimer = setInterval(function(){
            seconds -= 1;
            if(seconds > 0){
                countdown.textContent = 'Video ' + seconds + ' सेकंड में शुरू होगा…';
            }else{
                clearInterval(countdownTimer);
                countdown.textContent = '▶ PJMC Student…';
            }
        },1000);

        videoStartTimer = setTimeout(function(){
            postAction('played');

            const playPromise = video.play();

            if(playPromise && typeof playPromise.catch === 'function'){
                playPromise.catch(function(error){
                    /*
                     * Audible autoplay can still be blocked by the
                     * browser/WebView even after a prior click.
                     * Provide a clear manual play fallback.
                     */
                    console.warn('PJMC video autoplay blocked:', error);
                    playFallback.hidden = false;
                    countdown.textContent = '▶ Play दबाकर video शुरू करें';
                });
            }
        },2000);
    }

    function loadEligibleOffer(){
        fetch(apiUrl + '?action=eligible',{
            method:'GET',
            credentials:'same-origin',
            cache:'no-store',
            headers:{'X-Requested-With':'XMLHttpRequest'}
        })
        .then(function(response){
            if(!response.ok) throw new Error('Eligibility request failed');
            return response.json();
        })
        .then(function(data){
            if(!data || !data.success || !data.eligible || !data.offer){
                return;
            }

            currentOffer = data.offer;

            poster.src = currentOffer.poster_url;
            title.textContent = currentOffer.title || 'New Offer';

            description.textContent =
                currentOffer.description || 'एक नया special offer आपके लिए उपलब्ध है।';

            const delay = Math.max(
                0,
                Math.min(
                    600,
                    Number(currentOffer.display_delay_seconds || 0)
                )
            ) * 1000;

            clearTimeout(delayTimer);

            delayTimer = setTimeout(function(){
                if(!currentOffer) return;

                postAction('shown');
                showOverlay();
            },delay);
        })
        .catch(function(error){
            console.warn('PJMC Video Offer eligibility:', error);
        });
    }

    okBtn.addEventListener('click',function(){
        if(!currentOffer) return;
        startVideoAfterTwoSeconds();
    });

    playFallback.addEventListener('click',function(){
        playFallback.hidden = true;
        video.play().catch(function(){
            playFallback.hidden = false;
        });
    });

    video.addEventListener('ended',function(){
        postAction('completed');
        countdown.textContent = '✅ Video पूरा हो गया';
    });

    function closeAndTrack(){
        postAction('closed');
        hideOverlay();
    }

    closeBtn.addEventListener('click',closeAndTrack);
    doneBtn.addEventListener('click',closeAndTrack);

    overlay.addEventListener('click',function(event){
        if(event.target === overlay){
            closeAndTrack();
        }
    });

    document.addEventListener('keydown',function(event){
        if(event.key === 'Escape' && overlay.classList.contains('show')){
            closeAndTrack();
        }
    });

    /*
     * Check only after the page is fully loaded so the existing
     * Dashboard can render first.
     */
    window.addEventListener('load',function(){
        setTimeout(loadEligibleOffer,500);
    });
})();
</script>
