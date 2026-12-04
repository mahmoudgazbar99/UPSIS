import { DotLottie } from './dotlottie-web.js';

const SRC = 'https://lottie.host/69d1a4fe-c413-48fa-8be2-1fabbf4a48e1/p1z2mVMkDn.lottie';
const MSG = 'upsis:success-lottie';
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
let overlay = null;
let player = null;
let playing = false;

function closeOverlay() {
  playing = false;
  if (player) {
    player.destroy();
    player = null;
  }
  if (overlay) {
    overlay.remove();
    overlay = null;
  }
}

function openOverlayLocal() {
  if (playing || reduced) return false;
  playing = true;
  overlay = document.createElement('div');
  overlay.className = 'success-lottie-overlay';
  overlay.setAttribute('role', 'status');
  overlay.setAttribute('aria-label', 'Action réussie');
  const canvas = document.createElement('canvas');
  canvas.className = 'success-lottie';
  canvas.setAttribute('aria-hidden', 'true');
  overlay.appendChild(canvas);
  document.body.appendChild(overlay);
  player = new DotLottie({
    canvas,
    src: SRC,
    autoplay: true,
    loop: false,
    speed: 2.8,
    layout: { fit: 'contain', align: [0.5, 0.5] },
  });
  player.addEventListener('complete', closeOverlay);
  window.setTimeout(closeOverlay, 4200);
  return true;
}

function notifyParent() {
  if (window.parent === window) return false;
  try {
    window.parent.postMessage({ type: MSG }, window.location.origin);
    return true;
  } catch (error) {
    return false;
  }
}

function playSuccess() {
  if (reduced) return;
  /* Prefer the top shell so the badge covers Mac bureau chrome, not only the iframe. */
  if (window.parent !== window) {
    if (notifyParent()) return;
  }
  openOverlayLocal();
}

function watch(el) {
  if (!(el instanceof HTMLElement) || el.dataset.lottieReady === '1') return;
  el.dataset.lottieReady = '1';
  playSuccess();
}

function scan(root) {
  const scope = root && root.querySelectorAll ? root : document;
  scope.querySelectorAll('.alert-success, .student-space-alert.is-success').forEach(watch);
}

window.upsisPlaySuccessLottie = playSuccess;

window.addEventListener('message', function (event) {
  if (event.origin !== window.location.origin) return;
  const data = event.data;
  if (!data || data.type !== MSG) return;
  openOverlayLocal();
});

scan(document);
new MutationObserver(function (records) {
  records.forEach(function (record) {
    record.addedNodes.forEach(function (node) {
      if (!(node instanceof HTMLElement)) return;
      if (node.matches('.alert-success, .student-space-alert.is-success')) watch(node);
      scan(node);
    });
  });
}).observe(document.body, { childList: true, subtree: true });
