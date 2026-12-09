// ── Verified badge: inject checkmark next to verified sender names in messages ──
    function applyAdminBadges() {
      const vSet = (typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds) ? verifiedAccountIds : window.verifiedAccountIdsSet;
      if (!vSet) return;

      const prevST = chatBox ? chatBox.scrollTop : 0;
      let hasMutated = false;

      document.querySelectorAll('.message-container[data-sender-id]').forEach(function(container) {
        const sid = Number(container.dataset.senderId);
        const senderEl = container.querySelector('.message-sender');
        if (!senderEl) return;
        const badge = senderEl.querySelector('.verified-badge');
        const shouldHave = vSet.has(sid);
        if (shouldHave && !badge) {
          injectBadge(senderEl);
          hasMutated = true;
        } else if (!shouldHave && badge) {
          badge.remove();
          hasMutated = true;
        }
      });

      if (hasMutated && chatBox && Math.abs(chatBox.scrollTop - prevST) > 0) {
        chatBox.scrollTop = prevST;
      }
    }
    window.applyAdminBadges = applyAdminBadges;

    function injectBadge(el) {
      if (!el) return;
      if (el.querySelector && el.querySelector('.verified-badge')) return;
      const badge = document.createElement('span');
      badge.className = 'verified-badge';
      badge.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
        <circle cx="12" cy="12" r="12" fill="#1b74e4"/>
        <path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>`;
      el.appendChild(badge);
    }
    window.injectBadge = injectBadge;

    // ── Profile picture in the header, next to the DM partner's name ──
    // Pass the user object (needs .name/.full_name + .avatar_url) to show
    // their avatar, or null/undefined to hide it (Global Chat, admin spy
    // conversations, or no conversation open).
    function applyHeaderAvatar(u) {
      if (!chatHeaderAvatar) return;
      if (!u) {
        if (chatHeaderAvatar.style.display !== 'none') {
          chatHeaderAvatar.style.display = 'none';
          chatHeaderAvatar.innerHTML = '';
          delete chatHeaderAvatar.dataset.avatarUrl;
          delete chatHeaderAvatar.dataset.initials;
        }
        return;
      }
      const displayName = u.name || u.full_name || '';
      const initials = getInitials(displayName || '?');
      const avatarUrl = u.avatar_url || '';
      if (avatarUrl) {
        chatHeaderAvatar.style.background = 'transparent';
        chatHeaderAvatar.style.backgroundColor = 'transparent';
      } else {
        chatHeaderAvatar.style.background = '';
        chatHeaderAvatar.style.backgroundColor = '';
      }
      // Cache last-rendered values so re-syncing on every poll doesn't
      // needlessly rebuild the <img> (and re-trigger its network load).
      if (chatHeaderAvatar.dataset.avatarUrl === avatarUrl && chatHeaderAvatar.dataset.initials === initials && chatHeaderAvatar.style.display === 'flex' && (!avatarUrl || chatHeaderAvatar.querySelector('img'))) {
        return;
      }
      chatHeaderAvatar.innerHTML = avatarInnerHtml(u.avatar_url, initials);
      chatHeaderAvatar.dataset.avatarUrl = avatarUrl;
      chatHeaderAvatar.dataset.initials = initials;
      chatHeaderAvatar.style.display = 'flex';
      chatHeaderAvatar.setAttribute('draggable', 'false');
      const headerImg = chatHeaderAvatar.querySelector('img');
      if (headerImg) {
        headerImg.setAttribute('draggable', 'false');
        headerImg.ondragstart = function() { return false; };
      }
    }
    window.applyHeaderAvatar = applyHeaderAvatar;

    // ── Verified badge on the chat header (1-on-1 DM title) ──
    // Re-checks every time so switching between conversations correctly adds/removes the badge.
    // Injected into chatHeaderTitle.parentElement (.header-left, a flex row),
    // NOT into chatHeaderTitle (the <h1>) itself — the h1 has text-overflow:
    // ellipsis for long names, and appending the badge inside it let the
    // browser's own truncation swallow the SVG whenever the name nearly
    // filled the header, showing "…" instead of the checkmark.
    function applyHeaderAdminBadge() {
      const headerBadgeParent = document.getElementById('chatHeaderTitleRow') || (chatHeaderTitle ? chatHeaderTitle.parentElement : null) || chatHeaderTitle;
      if (!headerBadgeParent) return;
      const existing = headerBadgeParent.querySelector('.verified-badge');
      const vSet = (typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds) ? verifiedAccountIds : window.verifiedAccountIdsSet;
      const isTrueGlobalChat = (isGlobalChat && (window.activeChannel === 'global' || !window.activeChannel)) || (activeAdminConv === 'global');
      const isVerifiedUserDm = Boolean(activeDMAccountId && vSet && vSet.has(Number(activeDMAccountId)));
      const shouldHave = isTrueGlobalChat || isVerifiedUserDm;
      if (shouldHave) {
        if (!existing) injectBadge(headerBadgeParent);
      } else if (existing) {
        existing.remove();
      }
    }
    window.applyHeaderAdminBadge = applyHeaderAdminBadge;
    
    // ── Image Viewer Modal ──────────────────────────────────────────────
    // Clicking any chat image (class="chat-viewable-image", rendered by
    // load.php / load_dm.php / load_dm_admin.php) opens it here in an
    // in-page overlay with an X button, instead of the old behavior of
    // opening the full image in a brand new browser tab. Uses event
    // delegation on document since message bubbles (and their images) are
    // constantly re-rendered by chat polling.
    const imageViewerModal       = document.getElementById('imageViewerModal');
    const imageViewerImg         = document.getElementById('imageViewerImg');
    const imageViewerCloseBtn    = document.getElementById('imageViewerCloseBtn');
    const imageViewerDownloadBtn = document.getElementById('imageViewerDownloadBtn');

    function openImageViewer(src, alt, thumbSrc) {
      if (!imageViewerModal || !imageViewerImg) return;
      delete imageViewerImg.dataset.retryDone;

      // If we have a thumbnail preview, display it immediately so user sees something while full image loads
      if (thumbSrc) {
        imageViewerImg.src = thumbSrc;
      }

      imageViewerImg.onerror = function() {
        const fnMatch = src.match(/uploads\/([^?#]+)/);
        if (fnMatch && !this.dataset.retryDone) {
          this.dataset.retryDone = '1';
          const fn = decodeURIComponent(fnMatch[1]);
          fetch('load_cached_media.php?file=' + encodeURIComponent(fn))
            .then(function(r) { return r.json(); })
            .then(function(d) {
              if (d && d.success && imageViewerImg && imageViewerModal.classList.contains('active')) {
                imageViewerImg.src = d.url + '?t=' + Date.now();
              }
            }).catch(function() {});
        }
      };

      if (!thumbSrc || thumbSrc === src) {
        imageViewerImg.src = src;
      } else {
        // Preload full high-res image and swap when loaded
        const fullImg = new Image();
        fullImg.onload = function() {
          if (imageViewerImg && imageViewerModal.classList.contains('active')) {
            imageViewerImg.src = fullImg.src;
          }
        };
        fullImg.onerror = function() {
          const fnMatch = src.match(/uploads\/([^?#]+)/);
          if (fnMatch && !imageViewerImg.dataset.retryDone) {
            imageViewerImg.dataset.retryDone = '1';
            const fn = decodeURIComponent(fnMatch[1]);
            fetch('load_cached_media.php?file=' + encodeURIComponent(fn))
              .then(function(r) { return r.json(); })
              .then(function(d) {
                if (d && d.success && imageViewerImg && imageViewerModal.classList.contains('active')) {
                  imageViewerImg.src = d.url + '?t=' + Date.now();
                }
              }).catch(function() {});
          }
        };
        fullImg.src = src;
      }

      imageViewerImg.alt = alt || '';
      imageViewerModal.style.display = 'flex';
      // Force reflow so the opacity/visibility transition actually plays.
      void imageViewerModal.offsetWidth;
      imageViewerModal.classList.add('active');
      imageViewerModal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      ivResetTransform();
    }

    function closeImageViewer() {
      if (!imageViewerModal) return;
      imageViewerModal.classList.remove('active');
      imageViewerModal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
      ivResetTransform();
      setTimeout(function() {
        if (!imageViewerModal.classList.contains('active')) {
          imageViewerModal.style.display = 'none';
          if (imageViewerImg) imageViewerImg.src = '';
        }
      }, 200);
    }

    // ── Image Viewer: pinch-to-zoom / pan, scoped to the image only ────────
    // The app's viewport meta allows page pinch-zoom (needed elsewhere), so
    // without this, a two-finger pinch on the preview image would zoom the
    // whole browser page instead of the image — and that zoom would still be
    // there after the modal closed, leaving the rest of the chat UI zoomed
    // in too. touch-action: none (see CSS) stops the browser from handling
    // the gesture natively; everything below reimplements pinch-zoom, pan,
    // and double-tap-to-zoom for the <img> itself via a CSS transform, which
    // is fully reset on close and never touches the page's own zoom level.
    let ivScale = 1, ivTx = 0, ivTy = 0;
    const IV_MIN_SCALE = 1;
    const IV_MAX_SCALE = 4;
    let ivBaseRect = null;       // untransformed layout box of the image
    let ivMode = null;           // 'pinch' | 'pan' | null
    let ivPinchStartDist = 0, ivPinchStartScale = 1;
    let ivAnchorU = 0.5, ivAnchorV = 0.5; // fractional point under the fingers, kept fixed while pinching
    let ivPanLastX = 0, ivPanLastY = 0;
    let ivLastTapTime = 0, ivLastTapX = 0, ivLastTapY = 0;

    function ivApplyTransform() {
      if (!imageViewerImg) return;
      imageViewerImg.style.transform = 'translate(' + ivTx + 'px,' + ivTy + 'px) scale(' + ivScale + ')';
      imageViewerImg.classList.toggle('iv-zoomed', ivScale > 1);
    }

    function ivResetTransform() {
      ivScale = 1;
      ivTx = 0;
      ivTy = 0;
      ivMode = null;
      if (imageViewerImg) {
        imageViewerImg.style.transition = 'none';
        ivApplyTransform();
      }
    }

    function ivClampTranslate() {
      if (!ivBaseRect) return;
      const maxTx = Math.max((ivBaseRect.width * ivScale - ivBaseRect.width) / 2, 0);
      const maxTy = Math.max((ivBaseRect.height * ivScale - ivBaseRect.height) / 2, 0);
      ivTx = Math.min(Math.max(ivTx, -maxTx), maxTx);
      ivTy = Math.min(Math.max(ivTy, -maxTy), maxTy);
    }

    function ivDist(t0, t1) {
      return Math.hypot(t1.clientX - t0.clientX, t1.clientY - t0.clientY);
    }

    function ivEnsureBaseRect() {
      if (ivScale === 1 && ivTx === 0 && ivTy === 0) {
        ivBaseRect = imageViewerImg.getBoundingClientRect();
      }
    }

    function ivZoomAt(clientX, clientY, targetScale, smooth) {
      if (!ivBaseRect) return;
      const bcx = ivBaseRect.left + ivBaseRect.width / 2;
      const bcy = ivBaseRect.top + ivBaseRect.height / 2;
      const u = 0.5 + (clientX - bcx - ivTx) / (ivBaseRect.width * ivScale);
      const v = 0.5 + (clientY - bcy - ivTy) / (ivBaseRect.height * ivScale);
      ivScale = Math.min(Math.max(targetScale, IV_MIN_SCALE), IV_MAX_SCALE);
      if (ivScale <= IV_MIN_SCALE + 0.001) {
        // Back at (or below) the natural size — snap fully centered.
        ivScale = IV_MIN_SCALE;
        ivTx = 0;
        ivTy = 0;
      } else {
        ivTx = clientX - bcx - (u - 0.5) * ivBaseRect.width * ivScale;
        ivTy = clientY - bcy - (v - 0.5) * ivBaseRect.height * ivScale;
        ivClampTranslate();
      }
      imageViewerImg.style.transition = smooth ? 'transform 0.2s ease' : 'none';
      ivApplyTransform();
    }

    if (imageViewerImg) {
      imageViewerImg.addEventListener('touchstart', function(e) {
        imageViewerImg.style.transition = 'none';
        if (ivScale === 1 && ivTx === 0 && ivTy === 0) {
          // Capture the natural (untransformed) layout box while at rest.
          ivBaseRect = imageViewerImg.getBoundingClientRect();
        }
        if (e.touches.length === 2) {
          e.preventDefault();
          ivMode = 'pinch';
          ivPinchStartDist = ivDist(e.touches[0], e.touches[1]);
          ivPinchStartScale = ivScale;
          const mx = (e.touches[0].clientX + e.touches[1].clientX) / 2;
          const my = (e.touches[0].clientY + e.touches[1].clientY) / 2;
          const bcx = ivBaseRect.left + ivBaseRect.width / 2;
          const bcy = ivBaseRect.top + ivBaseRect.height / 2;
          ivAnchorU = 0.5 + (mx - bcx - ivTx) / (ivBaseRect.width * ivScale);
          ivAnchorV = 0.5 + (my - bcy - ivTy) / (ivBaseRect.height * ivScale);
        } else if (e.touches.length === 1) {
          const now = Date.now();
          const t = e.touches[0];
          if (now - ivLastTapTime < 300 && Math.hypot(t.clientX - ivLastTapX, t.clientY - ivLastTapY) < 30) {
            // Double-tap: toggle zoom in/out centered on the tap point.
            e.preventDefault();
            ivLastTapTime = 0;
            if (ivScale > 1) {
              ivResetTransform();
              imageViewerImg.style.transition = 'transform 0.2s ease';
              ivApplyTransform();
            } else {
              ivZoomAt(t.clientX, t.clientY, 2.5, true);
            }
            ivMode = null;
            return;
          }
          ivLastTapTime = now;
          ivLastTapX = t.clientX;
          ivLastTapY = t.clientY;
          if (ivScale > 1) {
            ivMode = 'pan';
            ivPanLastX = t.clientX;
            ivPanLastY = t.clientY;
          }
        }
      }, { passive: false });

      imageViewerImg.addEventListener('touchmove', function(e) {
        if (ivMode === 'pinch' && e.touches.length === 2) {
          e.preventDefault();
          const dist = ivDist(e.touches[0], e.touches[1]);
          const mx = (e.touches[0].clientX + e.touches[1].clientX) / 2;
          const my = (e.touches[0].clientY + e.touches[1].clientY) / 2;
          const newScale = Math.min(Math.max(ivPinchStartScale * (dist / ivPinchStartDist), IV_MIN_SCALE), IV_MAX_SCALE);
          const bcx = ivBaseRect.left + ivBaseRect.width / 2;
          const bcy = ivBaseRect.top + ivBaseRect.height / 2;
          ivScale = newScale;
          ivTx = mx - bcx - (ivAnchorU - 0.5) * ivBaseRect.width * ivScale;
          ivTy = my - bcy - (ivAnchorV - 0.5) * ivBaseRect.height * ivScale;
          ivClampTranslate();
          ivApplyTransform();
        } else if (ivMode === 'pan' && e.touches.length === 1) {
          e.preventDefault();
          const t = e.touches[0];
          ivTx += t.clientX - ivPanLastX;
          ivTy += t.clientY - ivPanLastY;
          ivPanLastX = t.clientX;
          ivPanLastY = t.clientY;
          ivClampTranslate();
          ivApplyTransform();
        }
      }, { passive: false });

      function ivTouchEnd(e) {
        if (e.touches.length === 0) {
          ivMode = null;
          if (ivScale <= 1) {
            ivResetTransform();
          }
        } else if (e.touches.length === 1) {
          // Dropped from pinch to a single finger — switch to panning if zoomed.
          ivMode = ivScale > 1 ? 'pan' : null;
          ivPanLastX = e.touches[0].clientX;
          ivPanLastY = e.touches[0].clientY;
        }
      }
      imageViewerImg.addEventListener('touchend', ivTouchEnd, { passive: true });
      imageViewerImg.addEventListener('touchcancel', ivTouchEnd, { passive: true });

      // ── Desktop: wheel-to-zoom, double-click-to-zoom, click-drag-to-pan ──
      imageViewerImg.addEventListener('wheel', function(e) {
        e.preventDefault();
        ivEnsureBaseRect();
        const factor = e.deltaY < 0 ? 1.15 : 1 / 1.15;
        ivZoomAt(e.clientX, e.clientY, ivScale * factor, false);
      }, { passive: false });

      imageViewerImg.addEventListener('dblclick', function(e) {
        ivEnsureBaseRect();
        if (ivScale > 1) {
          ivResetTransform();
          imageViewerImg.style.transition = 'transform 0.2s ease';
          ivApplyTransform();
        } else {
          ivZoomAt(e.clientX, e.clientY, 2.5, true);
        }
      });

      let ivMouseDown = false;
      imageViewerImg.addEventListener('mousedown', function(e) {
        if (ivScale <= 1) return;
        e.preventDefault();
        ivMouseDown = true;
        ivPanLastX = e.clientX;
        ivPanLastY = e.clientY;
        imageViewerImg.style.transition = 'none';
        imageViewerImg.classList.add('iv-dragging');
      });
      window.addEventListener('mousemove', function(e) {
        if (!ivMouseDown) return;
        ivTx += e.clientX - ivPanLastX;
        ivTy += e.clientY - ivPanLastY;
        ivPanLastX = e.clientX;
        ivPanLastY = e.clientY;
        ivClampTranslate();
        ivApplyTransform();
      });
      window.addEventListener('mouseup', function() {
        if (ivMouseDown) {
          ivMouseDown = false;
          imageViewerImg.classList.remove('iv-dragging');
        }
      });
    }

    // Open: delegated click on any rendered chat image.
    document.addEventListener('click', function(e) {
      if (typeof longPressJustFired !== 'undefined' && longPressJustFired) return;
      const img = e.target.closest('.chat-viewable-image');
      if (!img) return;
      e.preventDefault();
      openImageViewer(img.dataset.fullSrc || img.src, img.alt, img.src);
    });

    // ── On-demand loader for cached images purged from local uploads/ after 7 days ──
    const activeImageExpiryTimers = new Map();
    const knownUnavailableImages = new Set();
    window.knownUnavailableImages = knownUnavailableImages;

    function applyKnownUnavailableImages() {
      if (!chatBox || !knownUnavailableImages.size) return;
      chatBox.querySelectorAll('.chat-image-lazy-load, .chat-viewable-image, .reply-quote-lazy-load, .reply-quote-image-container:not(.reply-quote-broken)').forEach(function(el) {
        const fn = (el.getAttribute('data-file-name') || el.getAttribute('data-filename') || el.getAttribute('data-reply-file') || '').toLowerCase().trim();
        const cleanBase = fn.replace(/_thumb\.webp$/, '.webp');
        if (fn && (knownUnavailableImages.has(fn) || knownUnavailableImages.has(cleanBase))) {
          markImageUnavailable(el, fn);
        }
      });
    }
    window.applyKnownUnavailableImages = applyKnownUnavailableImages;

    function revertImageToLazyLoad(img, filename) {
      if (!img || !img.parentNode) return;
      if (activeImageExpiryTimers.has(img)) {
        clearTimeout(activeImageExpiryTimers.get(img));
        activeImageExpiryTimers.delete(img);
      }

      const fnLower = (filename || '').toLowerCase().trim();
      const cleanBase = fnLower.replace(/_thumb\.webp$/, '.webp');
      const thumbBase = cleanBase.replace(/\.webp$/, '_thumb.webp');
      if (knownUnavailableImages.has(fnLower) || knownUnavailableImages.has(cleanBase) || knownUnavailableImages.has(thumbBase)) {
        markImageUnavailable(img, filename);
        return;
      }

      const loadBtn = document.createElement('div');
      loadBtn.className = 'chat-image-lazy-load';
      loadBtn.dataset.filename = filename;
      loadBtn.setAttribute('data-file-name', filename);
      loadBtn.setAttribute('style', 'width:140px;height:140px;aspect-ratio:1/1;border-radius:12px;');
      loadBtn.title = 'Click to load image from the server';
      loadBtn.onclick = function() { loadCachedImage(loadBtn); };
      loadBtn.innerHTML = '<div class="load-img-inner">' +
        '<svg class="load-img-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
        '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>' +
        '</svg>' +
        '<span class="load-img-label">Load image</span>' +
        '</div>';

      // Hide hover reply button if it was anchored to this container, and cancel active reply if replying to this
      const container = img.closest('.message-container');
      if (typeof hoveredReplyContainer !== 'undefined' && hoveredReplyContainer === container) {
        if (typeof hoverReplyBtn !== 'undefined' && hoverReplyBtn) hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
      }
      if (container && typeof hideReplyBanner === 'function' && typeof replyState !== 'undefined' && replyState && replyState.msgId === container.getAttribute('data-msg-id')) {
        hideReplyBanner();
      }

      img.replaceWith(loadBtn);
    }
    window.revertImageToLazyLoad = revertImageToLazyLoad;

    function revertReplyQuoteToLazyLoad(rq, filename) {
      if (!rq) return;
      const fnLower = (filename || '').toLowerCase().trim();
      const cleanBase = fnLower.replace(/_thumb\.webp$/, '.webp');
      const thumbBase = cleanBase.replace(/\.webp$/, '_thumb.webp');
      if (knownUnavailableImages.has(fnLower) || knownUnavailableImages.has(cleanBase) || knownUnavailableImages.has(thumbBase)) {
        markImageUnavailable(rq, filename);
        return;
      }

      rq.className = 'reply-quote reply-quote-image-container reply-quote-lazy-load';
      rq.setAttribute('data-reply-file', filename);
      rq.setAttribute('data-filename', filename);
      rq.title = 'Click to load image from the server';
      rq.onclick = function() { loadCachedImage(rq); };
      rq.innerHTML = '<div class="load-img-inner">' +
        '<svg class="load-img-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
        '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>' +
        '</svg>' +
        '<span class="load-img-label">Load image</span>' +
        '</div>';
    }
    window.revertReplyQuoteToLazyLoad = revertReplyQuoteToLazyLoad;

    function handleMediaExpired(filename) {
      if (!filename || !chatBox) return;
      const cleanBase  = filename.replace(/_thumb\.webp$/i, '.webp').trim();
      const thumbBase  = cleanBase.replace(/\.webp$/i, '_thumb.webp').trim();
      const cleanLower = cleanBase.toLowerCase();
      const thumbLower = thumbBase.toLowerCase();
      const fnLower    = filename.toLowerCase().trim();

      // 1. Revert any chat-viewable-image matching this file
      const imgElements = chatBox.querySelectorAll('img.chat-viewable-image, .message-media img');
      imgElements.forEach(function(img) {
        if (img.closest('.reply-quote')) return;
        let fn = (img.getAttribute('data-file-name') || img.getAttribute('data-filename') || img.alt || '').toLowerCase().trim();
        const src = (img.getAttribute('data-full-src') || img.src || '').toLowerCase();

        let matches = (fn === cleanLower || fn === thumbLower || fn === fnLower);
        if (!matches) {
          if (src.includes('/' + cleanLower) || src.includes('/' + thumbLower) ||
              src.includes('file=' + cleanLower) || src.includes('file=' + thumbLower) ||
              src.includes(cleanLower) || src.includes(thumbLower)) {
            matches = true;
          }
        }
        if (matches) {
          revertImageToLazyLoad(img, cleanBase);
        }
      });

      // 2. Revert any reply quotes matching this file to "Load image" style card
      const replyQuotes = chatBox.querySelectorAll('.reply-quote-image-container:not(.reply-quote-broken)');
      replyQuotes.forEach(function(rq) {
        let rqFn = (rq.getAttribute('data-reply-file') || rq.getAttribute('data-filename') || '').toLowerCase().trim();
        if (!rqFn) {
          const rqImg = rq.querySelector('img');
          if (rqImg) {
            const rqSrc = (rqImg.getAttribute('src') || '').toLowerCase();
            if (rqSrc.includes('/' + cleanLower) || rqSrc.includes('/' + thumbLower) ||
                rqSrc.includes('file=' + cleanLower) || rqSrc.includes('file=' + thumbLower) ||
                rqSrc.includes(cleanLower) || rqSrc.includes(thumbLower)) {
              rqFn = cleanLower;
            }
          }
        }
        if (rqFn === cleanLower || rqFn === thumbLower || rqFn === fnLower) {
          revertReplyQuoteToLazyLoad(rq, cleanBase);
        }
      });

      // 3. If image viewer is currently active displaying this image, close it
      if (typeof imageViewerModal !== 'undefined' && imageViewerModal && imageViewerModal.classList.contains('active')) {
        const ivImg = document.getElementById('imageViewerImg');
        if (ivImg) {
          const ivSrc = (ivImg.getAttribute('src') || '').toLowerCase();
          if (ivSrc.includes(cleanLower) || ivSrc.includes(thumbLower)) {
            closeImageViewer();
          }
        }
      }
    }
    window.handleMediaExpired = handleMediaExpired;

    function scheduleImageCacheExpiry(img, filename) {
      if (!img || !filename) return;
      if (activeImageExpiryTimers.has(img)) {
        clearTimeout(activeImageExpiryTimers.get(img));
      }

      const cleanBase = filename.replace(/_thumb\.webp$/, '.webp');
      const timerId = setTimeout(function() {
        activeImageExpiryTimers.delete(img);
        if (!img || !img.parentNode) return;
        if (!document.body.contains(img)) return;

        // Call backend to prune the expired file from local uploads/ folder and notify peers
        fetch('load_cached_media.php?action=prune&file=' + encodeURIComponent(cleanBase), { method: 'POST' })
          .catch(function() {});

        // Revert img element and reply quote(s) back to "Load image" style cards
        handleMediaExpired(cleanBase);
      }, 604800000); // 7 days (604,800 seconds)

      activeImageExpiryTimers.set(img, timerId);
    }

    function loadCachedImage(el) {
      if (!el || el.classList.contains('loading')) return;
      const filename = el.dataset.filename || el.dataset.replyFile;
      if (!filename) return;

      el.classList.add('loading');
      const label = el.querySelector('.load-img-label');
      const originalText = label ? label.textContent : '';
      if (label) label.textContent = 'Loading...';

      fetch('load_cached_media.php?file=' + encodeURIComponent(filename))
        .then(function(res) {
          return res.json();
        })
        .then(function(data) {
          if (data && data.success) {
            const cleanBase = filename.replace(/_thumb\.webp$/, '.webp');
            const mainImgUrl = data.url;
            const thumbImgUrl = data.thumb_url || data.url;

            // 1. Rehydrate any reply quotes waiting for this image
            const replyQuotes = document.querySelectorAll(`.reply-quote-image-container[data-reply-file="${cleanBase}"]`);
            replyQuotes.forEach(function(rq) {
              rq.className = 'reply-quote reply-quote-image-container';
              rq.title = '';
              rq.onclick = null;
              rq.innerHTML = `<img src="${thumbImgUrl}" class="reply-quote-image" alt="" referrerpolicy="no-referrer" draggable="false">`;
            });

            // 2. Rehydrate all .chat-image-lazy-load buttons for this file
            const lazyButtons = document.querySelectorAll(`.chat-image-lazy-load[data-filename="${cleanBase}"], .chat-image-lazy-load[data-filename="${filename}"]`);
            lazyButtons.forEach(function(card) {
              const img = document.createElement('img');
              img.src = thumbImgUrl;
              img.dataset.fullSrc = mainImgUrl;
              img.dataset.fileName = cleanBase;
              img.alt = cleanBase;
              img.className = 'chat-viewable-image';
              img.loading = 'eager';
              img.decoding = 'async';
              img.draggable = false;
              img.style.cssText = 'width:100%;max-width:240px;max-height:260px;height:auto;border-radius:12px;display:block;cursor:pointer;object-fit:cover;box-shadow:0 2px 8px rgba(0,0,0,0.18);';
              card.replaceWith(img);
              scheduleImageCacheExpiry(img, cleanBase);
            });

            // If the clicked element itself was a reply quote or lazy card not captured above
            if (el.parentNode) {
              if (el.classList.contains('reply-quote-lazy-load') || el.classList.contains('reply-quote-image-container')) {
                el.className = 'reply-quote reply-quote-image-container';
                el.title = '';
                el.onclick = null;
                el.innerHTML = `<img src="${thumbImgUrl}" class="reply-quote-image" alt="" referrerpolicy="no-referrer" draggable="false">`;
              } else if (el.classList.contains('chat-image-lazy-load')) {
                const img = document.createElement('img');
                img.src = thumbImgUrl;
                img.dataset.fullSrc = mainImgUrl;
                img.dataset.fileName = cleanBase;
                img.alt = cleanBase;
                img.className = 'chat-viewable-image';
                img.loading = 'eager';
                img.decoding = 'async';
                img.draggable = false;
                img.style.cssText = 'width:100%;max-width:240px;max-height:260px;height:auto;border-radius:12px;display:block;cursor:pointer;object-fit:cover;box-shadow:0 2px 8px rgba(0,0,0,0.18);';
                el.replaceWith(img);
                scheduleImageCacheExpiry(img, cleanBase);
              }
            }
          } else if (data && data.not_found) {
            // File confirmed not found on Google Drive (deleted/unavailable) -> convert to red note bubble
            markImageUnavailable(el, filename);
          } else {
            // Transient error -> restore button state so user can retry
            el.classList.remove('loading');
            if (label) label.textContent = originalText || 'Load image';
          }
        })
        .catch(function(err) {
          console.error('[Chatify Cache] Failed to load cached image:', err);
          el.classList.remove('loading');
          if (label) label.textContent = originalText || 'Load image';
        });
    }
    window.loadCachedImage = loadCachedImage;

    function markImageUnavailable(el, filename) {
      const targetFn = filename || (el && (el.dataset?.filename || el.dataset?.replyFile || (typeof el.getAttribute === 'function' ? (el.getAttribute('data-file-name') || el.getAttribute('data-reply-file')) : ''))) || '';
      const cleanBase = targetFn.replace(/_thumb\.webp$/, '.webp').trim();
      const thumbBase = cleanBase.replace(/\.webp$/, '_thumb.webp').trim();

      if (targetFn)  knownUnavailableImages.add(targetFn.toLowerCase());
      if (cleanBase) knownUnavailableImages.add(cleanBase.toLowerCase());
      if (thumbBase) knownUnavailableImages.add(thumbBase.toLowerCase());

      const cleanEsc = escapeHtml(cleanBase);
      const brokenHtml = `<div class="chat-image-broken" data-filename="${cleanEsc}" data-file-name="${cleanEsc}" style="width:140px;height:140px;aspect-ratio:1/1;border-radius:12px;" title="Image unavailable from the server">` +
        '<div class="broken-img-inner">' +
        '<svg class="broken-img-icon" viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
        '<line x1="2" y1="2" x2="22" y2="22"/><path d="M10.41 10.41a2 2 0 1 0-2.83-2.83"/><line x1="13.5" y1="13.5" x2="6" y2="21"/><line x1="18" y1="12" x2="21" y2="15"/><path d="M3.59 3.59A1.99 1.99 0 0 0 3 5v14a2 2 0 0 0 2 2h14c.55 0 1.05-.22 1.41-.59"/><path d="M21 15V5a2 2 0 0 0-2-2H9"/>' +
        '</svg><span class="broken-img-label">Image unavailable</span></div></div>';

      const brokenQuoteHtml = '<div class="broken-img-inner">' +
        '<svg class="broken-img-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
        '<line x1="2" y1="2" x2="22" y2="22"/><path d="M10.41 10.41a2 2 0 1 0-2.83-2.83"/><line x1="13.5" y1="13.5" x2="6" y2="21"/><line x1="18" y1="12" x2="21" y2="15"/><path d="M3.59 3.59A1.99 1.99 0 0 0 3 5v14a2 2 0 0 0 2 2h14c.55 0 1.05-.22 1.41-.59"/><path d="M21 15V5a2 2 0 0 0-2-2H9"/>' +
        '</svg><span class="broken-img-label">Unavailable</span></div>';

      const replyQuotes = document.querySelectorAll(`.reply-quote-image-container[data-reply-file="${cleanBase}"], .reply-quote-lazy-load[data-filename="${cleanBase}"]`);
      replyQuotes.forEach(function(rq) {
        rq.className = 'reply-quote reply-quote-image-container reply-quote-broken';
        rq.title = 'Image unavailable from the server';
        rq.onclick = null;
        rq.setAttribute('data-reply-file', cleanBase);
        rq.setAttribute('data-filename', cleanBase);
        rq.innerHTML = brokenQuoteHtml;
      });

      if (el && (el.classList.contains('reply-quote') || el.classList.contains('reply-quote-lazy-load') || el.classList.contains('reply-quote-image-container'))) {
        el.className = 'reply-quote reply-quote-image-container reply-quote-broken';
        el.title = 'Image unavailable from the server';
        el.onclick = null;
        el.setAttribute('data-reply-file', cleanBase);
        el.setAttribute('data-filename', cleanBase);
        el.innerHTML = brokenQuoteHtml;
      }

      const mainCards = document.querySelectorAll(`.chat-image-lazy-load[data-filename="${cleanBase}"], .chat-image-lazy-load[data-filename="${thumbBase}"], .chat-image-lazy-load[data-filename="${targetFn}"], .chat-viewable-image[data-file-name="${cleanBase}"], .chat-viewable-image[data-file-name="${thumbBase}"], .chat-viewable-image[data-file-name="${targetFn}"]`);
      const allCards = Array.from(mainCards);
      if (el && (el.classList.contains('chat-image-lazy-load') || el.classList.contains('chat-viewable-image')) && !allCards.includes(el)) {
        allCards.push(el);
      }

      allCards.forEach(function(card) {
        const container = card.closest('.message-container');
        if (container) {
          if (typeof hoveredReplyContainer !== 'undefined' && hoveredReplyContainer === container) {
            if (typeof hoverReplyBtn !== 'undefined' && hoverReplyBtn) hoverReplyBtn.classList.remove('visible');
            hoveredReplyContainer = null;
          }
          if (typeof hideReplyBanner === 'function' && typeof replyState !== 'undefined' && replyState && replyState.msgId === container.getAttribute('data-msg-id')) {
            hideReplyBanner();
          }
        }
        const temp = document.createElement('div');
        temp.innerHTML = brokenHtml;
        const brokenEl = temp.firstElementChild;
        card.replaceWith(brokenEl);
      });

      // Synchronize dmMessageCache so subsequent instant paint never flashes "Load image"
      if (typeof dmMessageCache !== 'undefined' && chatBox) {
        const activeKey = activeDM || (activeDMAccountId ? String(activeDMAccountId) : null);
        if (activeKey) {
          const cached = dmMessageCache.get(activeKey) || (activeDMAccountId ? dmMessageCache.get('id_' + activeDMAccountId) : null);
          if (cached && cached._raw) {
            cached._raw.html = chatBox.innerHTML;
            cached.html = chatBox.innerHTML;
          }
        }
      }
    }
    window.markImageUnavailable = markImageUnavailable;

    function observeLazyImages() {
      if (!chatBox) return;
      const images = chatBox.querySelectorAll('img.chat-viewable-image');
      images.forEach(function(img) {
        let fn = img.getAttribute('data-file-name') || img.alt;
        if (!fn) {
          const src = img.getAttribute('data-full-src') || img.src || '';
          const m = src.match(/uploads\/([^?&#]+)/) || src.match(/[?&]file=([^&#]+)/);
          if (m) fn = decodeURIComponent(m[1]);
        }
        if (fn) {
          scheduleImageCacheExpiry(img, fn);
        }
      });
    }
    window.observeLazyImages = observeLazyImages;

    // Auto-replace any broken or missing chat images with lazy load button or red note
    document.addEventListener('error', function(e) {
      const target = e.target;
      if (target && target.tagName === 'IMG' && target.classList.contains('reply-quote-image')) {
        const rq = target.closest('.reply-quote-image-container') || target.closest('.reply-quote');
        if (rq) {
          const fn = rq.getAttribute('data-reply-file') || target.alt || '';
          const fnLower = fn.toLowerCase().trim();
          const cleanBase = fnLower.replace(/_thumb\.webp$/, '.webp');
          if (knownUnavailableImages.has(fnLower) || knownUnavailableImages.has(cleanBase)) {
            markImageUnavailable(rq, fn);
            return;
          }
          rq.className = 'reply-quote reply-quote-image-container reply-quote-lazy-load';
          rq.setAttribute('data-filename', cleanBase);
          rq.setAttribute('data-reply-file', cleanBase);
          rq.onclick = function() { loadCachedImage(this); };
          rq.innerHTML = `<div class="load-img-inner"><svg class="load-img-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg><span class="load-img-label">Load image</span></div>`;
        }
        return;
      }
      if (target && target.tagName === 'IMG' && target.classList.contains('chat-viewable-image')) {
        const fn = target.getAttribute('data-file-name') || target.alt || '';
        const fnLower = fn.toLowerCase().trim();
        const cleanBase = fnLower.replace(/_thumb\.webp$/, '.webp');

        if (knownUnavailableImages.has(fnLower) || knownUnavailableImages.has(cleanBase)) {
          markImageUnavailable(target, fn);
          return;
        }

        if (!target.dataset.retried) {
          target.dataset.retried = '1';
          setTimeout(function() {
            if (target && target.parentNode) {
              const baseSrc = target.src.replace(/([?&])_r=\d+/, '');
              target.src = baseSrc + (baseSrc.indexOf('?') >= 0 ? '&' : '?') + '_r=' + Date.now();
            }
          }, 800);
          return;
        }

        // If retried and still failed, mark as unavailable directly (never flash "Load image")
        markImageUnavailable(target, fn);
        return;
      }
    }, true);

    // ── Real-time Google Drive image checker ────────────────────────────────
    let imageVerifyTimer = null;
    let isVerifyingImages = false;

    function verifyChatImages() {
      if (isVerifyingImages || document.hidden) return;
      if (!chatBox) return;

      const loadedElements = chatBox.querySelectorAll('.chat-viewable-image, .reply-quote-image-container img');
      const lazyElements   = chatBox.querySelectorAll('.chat-image-lazy-load, .reply-quote-lazy-load');
      if (!loadedElements.length && !lazyElements.length) return;

      const loadedFiles = new Set();
      loadedElements.forEach(function(img) {
        let fn = img.getAttribute('data-file-name') || img.getAttribute('data-reply-file') || img.getAttribute('data-filename');
        if (!fn) {
          const src = img.getAttribute('data-full-src') || img.getAttribute('src') || '';
          const m = src.match(/[?&]file=([^&#]+)/) || src.match(/uploads\/([^?&#]+)/);
          if (m) fn = decodeURIComponent(m[1]);
        }
        if (fn) loadedFiles.add(fn);
      });

      const lazyFiles = new Set();
      lazyElements.forEach(function(el) {
        let fn = el.getAttribute('data-file-name') || el.getAttribute('data-reply-file') || el.getAttribute('data-filename');
        if (!fn) {
          const src = el.getAttribute('data-full-src') || el.getAttribute('src') || '';
          const m = src.match(/[?&]file=([^&#]+)/) || src.match(/uploads\/([^?&#]+)/);
          if (m) fn = decodeURIComponent(m[1]);
        }
        if (fn && !loadedFiles.has(fn)) lazyFiles.add(fn);
      });

      if (!loadedFiles.size && !lazyFiles.size) return;

      const payloadObj = {
        loaded: Array.from(loadedFiles),
        lazy: Array.from(lazyFiles),
        files: Array.from(new Set([...loadedFiles, ...lazyFiles]))
      };

      // Primary path: send over WebSocket (zero HTTP polling noise in Network tab)
      if (ws && ws.readyState === WebSocket.OPEN) {
        isVerifyingImages = true;
        try {
          ws.send(JSON.stringify(Object.assign({ type: 'check_media' }, payloadObj)));
          // Safety reset in case WS drops mid-flight before check_media_response arrives
          setTimeout(function() { isVerifyingImages = false; }, 5000);
          return;
        } catch (e) {
          isVerifyingImages = false;
        }
      }

      // Fallback path ONLY when WebSocket is disconnected
      isVerifyingImages = true;
      fetch('check_media.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payloadObj)
      })
      .then(function(r) { return r.json(); })
      .then(function(data) {
        isVerifyingImages = false;
        applyCheckMediaResult(data);
      })
      .catch(function() {
        isVerifyingImages = false;
      });
    }

    function applyCheckMediaResult(data) {
      isVerifyingImages = false;
      if (!chatBox || !data) return;
      if (data.success && Array.isArray(data.deleted) && data.deleted.length > 0) {
          const delSet = new Set();
          data.deleted.forEach(function(delFn) {
            const cleanBase = delFn.replace(/_thumb\.webp$/, '.webp').toLowerCase().trim();
            const thumbBase = cleanBase.replace(/\.webp$/, '_thumb.webp').toLowerCase().trim();
            delSet.add(delFn.toLowerCase().trim());
            delSet.add(cleanBase);
            delSet.add(thumbBase);
            knownUnavailableImages.add(delFn.toLowerCase().trim());
            knownUnavailableImages.add(cleanBase);
            knownUnavailableImages.add(thumbBase);
          });

          // 1. Process reply quotes FIRST — NEVER touch the message container
          chatBox.querySelectorAll('.reply-quote-image-container, .reply-quote-lazy-load').forEach(function(rq) {
            let fn = (rq.getAttribute('data-reply-file') || rq.getAttribute('data-filename') || '').toLowerCase().trim();
            if (!fn) {
              const img = rq.querySelector('img');
              if (img) {
                const src = img.getAttribute('src') || '';
                const m = src.match(/uploads\/([^?&#]+)/) || src.match(/[?&]file=([^&#]+)/);
                if (m) fn = decodeURIComponent(m[1]).toLowerCase().trim();
              }
            }
            if (fn && delSet.has(fn)) {
              const cleanEsc = escapeHtml(fn.replace(/_thumb\.webp$/, '.webp'));
              rq.className = 'reply-quote reply-quote-image-container reply-quote-broken';
              rq.onclick = null;
              rq.title = 'Image unavailable from the server';
              rq.setAttribute('data-filename', cleanEsc);
              rq.setAttribute('data-reply-file', cleanEsc);
              rq.innerHTML = '<div class="broken-img-inner">' +
                '<svg class="broken-img-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
                '<line x1="2" y1="2" x2="22" y2="22"/><path d="M10.41 10.41a2 2 0 1 0-2.83-2.83"/><line x1="13.5" y1="13.5" x2="6" y2="21"/><line x1="18" y1="12" x2="21" y2="15"/><path d="M3.59 3.59A1.99 1.99 0 0 0 3 5v14a2 2 0 0 0 2 2h14c.55 0 1.05-.22 1.41-.59"/><path d="M21 15V5a2 2 0 0 0-2-2H9"/>' +
                '</svg><span class="broken-img-label">Unavailable</span></div>';
            }
          });

          // 2. Process main message media separately — replace image/card directly with broken image placeholder
          chatBox.querySelectorAll('.message-container .chat-viewable-image, .message-container .chat-image-lazy-load').forEach(function(img) {
            if (img.closest('.reply-quote')) return;

            let fn = (img.getAttribute('data-file-name') || img.getAttribute('data-filename') || '').toLowerCase().trim();
            if (!fn) {
              const src = img.getAttribute('data-full-src') || img.getAttribute('src') || '';
              const m = src.match(/[?&]file=([^&#]+)/) || src.match(/uploads\/([^?&#]+)/);
              if (m) fn = decodeURIComponent(m[1]).toLowerCase().trim();
            }

            if (fn && delSet.has(fn)) {
              const container = img.closest('.message-container');
              if (container) {
                if (typeof hoveredReplyContainer !== 'undefined' && hoveredReplyContainer === container) {
                  if (typeof hoverReplyBtn !== 'undefined' && hoverReplyBtn) hoverReplyBtn.classList.remove('visible');
                  hoveredReplyContainer = null;
                }
                if (typeof hideReplyBanner === 'function' && typeof replyState !== 'undefined' && replyState && replyState.msgId === container.getAttribute('data-msg-id')) {
                  hideReplyBanner();
                }
              }
              const cleanEsc = escapeHtml(fn.replace(/_thumb\.webp$/, '.webp'));
              const temp = document.createElement('div');
              temp.innerHTML = `<div class="chat-image-broken" data-filename="${cleanEsc}" data-file-name="${cleanEsc}" style="width:140px;height:140px;aspect-ratio:1/1;border-radius:12px;" title="Image unavailable from the server">` +
                '<div class="broken-img-inner">' +
                '<svg class="broken-img-icon" viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
                '<line x1="2" y1="2" x2="22" y2="22"/><path d="M10.41 10.41a2 2 0 1 0-2.83-2.83"/><line x1="13.5" y1="13.5" x2="6" y2="21"/><line x1="18" y1="12" x2="21" y2="15"/><path d="M3.59 3.59A1.99 1.99 0 0 0 3 5v14a2 2 0 0 0 2 2h14c.55 0 1.05-.22 1.41-.59"/><path d="M21 15V5a2 2 0 0 0-2-2H9"/>' +
                '</svg><span class="broken-img-label">Image unavailable</span></div></div>';
              const brokenEl = temp.firstElementChild;
              img.replaceWith(brokenEl);
            }
          });

          // Synchronize dmMessageCache so subsequent instant paint never flashes "Load image"
          if (typeof dmMessageCache !== 'undefined' && chatBox) {
            const activeKey = activeDM || (activeDMAccountId ? String(activeDMAccountId) : null);
            if (activeKey) {
              const cached = dmMessageCache.get(activeKey) || (activeDMAccountId ? dmMessageCache.get('id_' + activeDMAccountId) : null);
              if (cached && cached._raw) {
                cached._raw.html = chatBox.innerHTML;
                cached.html = chatBox.innerHTML;
              }
            }
          }
        }

        if (data && data.success && Array.isArray(data.expired) && data.expired.length > 0) {
          data.expired.forEach(function(expFn) {
            handleMediaExpired(expFn);
          });
        }
    }
    window.applyCheckMediaResult = applyCheckMediaResult;

    let _verifyImagesDebounceTimer = null;
    function scheduleVerifyChatImages(delayMs = 800) {
      if (_verifyImagesDebounceTimer) clearTimeout(_verifyImagesDebounceTimer);
      _verifyImagesDebounceTimer = setTimeout(function() {
        _verifyImagesDebounceTimer = null;
        verifyChatImages();
      }, delayMs);
    }
    window.scheduleVerifyChatImages = scheduleVerifyChatImages;

    // Event/WebSocket-driven media verifier (replaces the old noisy 2.5s setInterval poll).
    // Media deletions/expirations are pushed over WS ('media_deleted' / 'media_expired') and
    // verified once over WS when media messages render in a conversation.
    function startRealtimeImageVerifier() {}
    startRealtimeImageVerifier();

    // Close: X button or Escape key.
    if (imageViewerCloseBtn) {
      imageViewerCloseBtn.addEventListener('click', closeImageViewer);
    }
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && imageViewerModal && imageViewerModal.classList.contains('active')) {
        closeImageViewer();
      }
    });

    // Download: button next to close button triggers download of currently viewed image
    function downloadCurrentImage() {
      if (!imageViewerImg || !imageViewerImg.src) return;
      const src = imageViewerImg.src;
      let filename = (imageViewerImg.alt && imageViewerImg.alt.trim()) ? imageViewerImg.alt.trim() : '';
      if (!filename) {
        try {
          const urlObj = new URL(src, window.location.href);
          const pathname = urlObj.pathname;
          filename = pathname.substring(pathname.lastIndexOf('/') + 1) || 'image.png';
        } catch(e) {
          filename = 'image.png';
        }
      }
      if (!filename.includes('.')) {
        filename += '.png';
      }

      fetch(src)
        .then(function(res) {
          if (!res.ok) throw new Error('Network response was not ok');
          return res.blob();
        })
        .then(function(blob) {
          const blobUrl = URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = blobUrl;
          a.download = filename;
          document.body.appendChild(a);
          a.click();
          setTimeout(function() {
            document.body.removeChild(a);
            URL.revokeObjectURL(blobUrl);
          }, 250);
        })
        .catch(function() {
          const a = document.createElement('a');
          a.href = src;
          a.download = filename;
          a.target = '_blank';
          document.body.appendChild(a);
          a.click();
          setTimeout(function() {
            document.body.removeChild(a);
          }, 250);
        });
    }

    if (imageViewerDownloadBtn) {
      imageViewerDownloadBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        downloadCurrentImage();
      });
    }

    // Logout modal DOM refs
    const logoutModal = document.getElementById("logoutModal");
    const logoutConfirmBtn = document.getElementById("logoutConfirm");
    const logoutCancelBtn = document.getElementById("logoutCancel");
    
    // Track if user is at bottom of chat
    let userScrolledUp = false;
    let shouldAutoScroll = true;
    let isSending = false;
    let unreadCount = 0;

    // Dark mode functionality — applies to all users (admin and non-admin)
    function syncDarkModeUI() {
      const root = document.documentElement;
      const isDark = root.getAttribute('data-theme') === 'dark';
      
      const moonIcon = document.getElementById('darkModeMoonIcon');
      const sunIcon = document.getElementById('darkModeSunIcon');
      const headerBtn = document.getElementById('darkModeHeaderBtn');
      const isThemeLocked = !!window.MESSIFY_FORCED_THEME;
      if (headerBtn) {
        headerBtn.style.display = isThemeLocked ? 'none' : '';
        headerBtn.title = isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode';
        headerBtn.setAttribute('aria-label', isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode');
      }
      if (moonIcon && sunIcon) {
        moonIcon.style.display = isDark ? 'none' : 'block';
        sunIcon.style.display = isDark ? 'block' : 'none';
      }

      const chk = document.getElementById('darkModeToggle');
      if (chk) {
        chk.checked = isDark;
        chk.disabled = isThemeLocked;
        const slider = chk.closest('label')?.querySelector('.slider-bg');
        const knob = chk.closest('label')?.querySelector('.slider-knob');
        if (slider) {
          slider.style.background = isDark ? '#1b74e4' : 'var(--border-color)';
          slider.style.opacity = isThemeLocked ? '0.5' : '1';
        }
        if (knob) knob.style.left = isDark ? '21px' : '3px';
      }
    }
    window.syncDarkModeUI = syncDarkModeUI;

    function toggleDarkMode(forceVal) {
      if (window.MESSIFY_FORCED_THEME) {
        const forcedDark = window.MESSIFY_FORCED_THEME === 'dark';
        if (forcedDark) {
          document.documentElement.setAttribute('data-theme', 'dark');
          document.body.setAttribute('data-theme', 'dark');
        } else {
          document.documentElement.removeAttribute('data-theme');
          document.body.removeAttribute('data-theme');
        }
        syncDarkModeUI();
        return;
      }
      const root = document.documentElement;
      const currentDark = root.getAttribute('data-theme') === 'dark';
      const enableDark = (typeof forceVal === 'boolean') ? forceVal : !currentDark;
      const nextState = enableDark ? 'enabled' : 'disabled';

      // Suppress per-element transition animations during theme flip for instant 60fps/120fps paint
      root.classList.add('theme-transitioning');

      if (enableDark) {
        root.setAttribute('data-theme', 'dark');
        document.body.setAttribute('data-theme', 'dark');
      } else {
        root.removeAttribute('data-theme');
        document.body.removeAttribute('data-theme');
      }

      syncDarkModeUI();

      // Release transition block on next frame
      requestAnimationFrame(function() {
        requestAnimationFrame(function() {
          root.classList.remove('theme-transitioning');
        });
      });

      // Fast persistence without blocking main thread
      try {
        localStorage.setItem('darkMode', nextState);
        document.cookie = "dark_mode=" + nextState + "; path=/; max-age=31536000; SameSite=Lax";
      } catch (e) {}
    }
    window.toggleDarkMode = toggleDarkMode;

    if (document.documentElement.hasAttribute('data-theme')) {
      document.body.setAttribute('data-theme', 'dark');
    }
    syncDarkModeUI();

    const darkModeInput = document.getElementById('darkModeToggle');
    if (darkModeInput) {
      darkModeInput.addEventListener('change', function() {
        toggleDarkMode(this.checked);
      });
    }
    const darkRow = document.getElementById('darkModeSettingsRow');
    if (darkRow) {
      darkRow.addEventListener('click', function(e) {
        if (e.target.closest('label') || e.target.closest('input')) return;
        toggleDarkMode();
      });
    }

    // Active user scroll tracking — prevents background polls / image loads
    // from triggering scrollToBottom jumps while the user is actively scrolling.
    // ── Active user touch & scroll tracking ──────────────────────────────────
    // Prevents background polls, image loads, and real-time updates from
    // dropping / snapping the scroll position while the user is holding their
    // finger on the screen or actively scrolling / backreading.
    let isTouchDown = false;
    window.isTouchDown = false;
    let isUserScrollingOrTouching = false;
    window.isUserScrollingOrTouching = false;
    let userScrollTouchTimeout = null;
    let programmaticBottomLockUntil = 0;

    function resetChatScrollTouchFlags(killMomentum = false) {
      isTouchDown = false;
      window.isTouchDown = false;
      isUserScrollingOrTouching = false;
      window.isUserScrollingOrTouching = false;
      if (userScrollTouchTimeout) {
        clearTimeout(userScrollTouchTimeout);
        userScrollTouchTimeout = null;
      }
      if (killMomentum && chatBox) {
        const prevOv = chatBox.style.overflowY;
        chatBox.style.overflowY = 'hidden';
        void chatBox.offsetHeight;
        chatBox.style.overflowY = prevOv || '';
      }
    }
    window.resetChatScrollTouchFlags = resetChatScrollTouchFlags;

    function handleChatTouchStart() {
      programmaticBottomLockUntil = 0;
      isTouchDown = true;
      window.isTouchDown = true;
      isUserScrollingOrTouching = true;
      window.isUserScrollingOrTouching = true;
      if (typeof clearFirstLoadScrollTimers === 'function') {
        clearFirstLoadScrollTimers();
      }
      if (userScrollTouchTimeout) {
        clearTimeout(userScrollTouchTimeout);
        userScrollTouchTimeout = null;
      }
      cancelActiveScrollAnimation();
    }

    function handleChatTouchMove() {
      isTouchDown = true;
      window.isTouchDown = true;
      isUserScrollingOrTouching = true;
      window.isUserScrollingOrTouching = true;
      if (userScrollTouchTimeout) {
        clearTimeout(userScrollTouchTimeout);
        userScrollTouchTimeout = null;
      }
    }

    function handleChatTouchEnd(e) {
      if (!e || !e.touches || e.touches.length === 0) {
        isTouchDown = false;
        window.isTouchDown = false;
        if (userScrollTouchTimeout) clearTimeout(userScrollTouchTimeout);
        userScrollTouchTimeout = setTimeout(function() {
          isUserScrollingOrTouching = false;
          window.isUserScrollingOrTouching = false;
        }, 1200);
      }
    }

    function handleChatTouchCancel() {
      isTouchDown = false;
      window.isTouchDown = false;
      if (userScrollTouchTimeout) clearTimeout(userScrollTouchTimeout);
      userScrollTouchTimeout = setTimeout(function() {
        isUserScrollingOrTouching = false;
        window.isUserScrollingOrTouching = false;
      }, 400);
    }

    function markUserScrollingActive() {
      programmaticBottomLockUntil = 0;
      isUserScrollingOrTouching = true;
      window.isUserScrollingOrTouching = true;
      if (typeof clearFirstLoadScrollTimers === 'function') {
        clearFirstLoadScrollTimers();
      }
      if (userScrollTouchTimeout) clearTimeout(userScrollTouchTimeout);
      userScrollTouchTimeout = setTimeout(function() {
        if (!isTouchDown) {
          isUserScrollingOrTouching = false;
          window.isUserScrollingOrTouching = false;
        }
      }, 800);
    }

    if (chatBox) {
      chatBox.addEventListener('touchstart', handleChatTouchStart, { passive: true });
      chatBox.addEventListener('touchmove', handleChatTouchMove, { passive: true });
      chatBox.addEventListener('touchend', handleChatTouchEnd, { passive: true });
      chatBox.addEventListener('touchcancel', handleChatTouchCancel, { passive: true });
      chatBox.addEventListener('wheel', markUserScrollingActive, { passive: true });
      chatBox.addEventListener('mousedown', function(e) {
        // Clicking the scrollbar track/thumb indicates manual user scroll
        if (e.offsetX >= chatBox.clientWidth - 16) {
          markUserScrollingActive();
        }
      }, { passive: true });
      if (window.PointerEvent) {
        chatBox.addEventListener('pointerdown', function(e) {
          if (e.pointerType === 'touch') handleChatTouchStart();
        }, { passive: true });
        chatBox.addEventListener('pointerup', function(e) {
          if (e.pointerType === 'touch') handleChatTouchEnd(e);
        }, { passive: true });
        chatBox.addEventListener('pointercancel', function(e) {
          if (e.pointerType === 'touch') handleChatTouchCancel();
        }, { passive: true });
      }
    }

    // Enhanced scroll management
    let activeScrollAnimationId = null;
    function cancelActiveScrollAnimation() {
      if (activeScrollAnimationId) {
        cancelAnimationFrame(activeScrollAnimationId);
        activeScrollAnimationId = null;
      }
    }
    window.cancelActiveScrollAnimation = cancelActiveScrollAnimation;

    let firstLoadScrollTimers = [];
    function clearFirstLoadScrollTimers() {
      firstLoadScrollTimers.forEach(t => clearTimeout(t));
      firstLoadScrollTimers = [];
    }
    window.clearFirstLoadScrollTimers = clearFirstLoadScrollTimers;

    function isAtBottom() {
      return (chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight) <= 35;
    }
    window.isAtBottom = isAtBottom;

    function scrollToBottom(force = false, instant = false, userExplicit = false) {
      // NEVER snap or jump scroll position while user is actively holding their finger on the chat UI
      if ((isTouchDown || window.isTouchDown) && !userExplicit) return;

      // Never snap or jump scroll position while user is actively scrolling / during momentum
      if ((isUserScrollingOrTouching || window.isUserScrollingOrTouching) && !userExplicit) return;

      const viewingOlder = (isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder)) || window.replyJumpActive || userScrolledUp;
      if (viewingOlder && !userExplicit) return;

      cancelActiveScrollAnimation();

      if (force || shouldAutoScroll || userExplicit) {
        if (userExplicit) {
          programmaticBottomLockUntil = Math.max(programmaticBottomLockUntil, performance.now() + 450);
        }
        // Instant scroll — no animation (used on page load / switch / refresh / send)
        if (instant) {
          chatBox.scrollTop = chatBox.scrollHeight;
          // Double-rAF for mobile / delayed reflow (textarea collapse, reply banner hide, animations)
          requestAnimationFrame(function() {
            chatBox.scrollTop = chatBox.scrollHeight;
            requestAnimationFrame(function() {
              chatBox.scrollTop = chatBox.scrollHeight;
              hideScrollIndicator();
            });
          });
          return;
        }

        const start = chatBox.scrollTop;
        const target = chatBox.scrollHeight;
        const distance = target - start;
        if (distance <= 0) { hideScrollIndicator(); return; }

        const duration = Math.min(300, Math.max(120, distance * 0.3));
        const startTime = performance.now();

        function animateScroll(currentTime) {
          const elapsed = currentTime - startTime;
          const progress = Math.min(elapsed / duration, 1);
          // Ease out cubic
          const ease = 1 - Math.pow(1 - progress, 3);
          chatBox.scrollTop = start + distance * ease;

          if (progress < 1) {
            activeScrollAnimationId = requestAnimationFrame(animateScroll);
          } else {
            chatBox.scrollTop = chatBox.scrollHeight;
            hideScrollIndicator();
            activeScrollAnimationId = null;
          }
        }

        activeScrollAnimationId = requestAnimationFrame(animateScroll);
      }
    }
     
    function handleFirstLoadScroll(skipMarkRead = false) {
      // Clear any stale scroll tracking from session storage so every open starts at the latest chat
      const activeKey = isGlobalChat ? '__global__' : (activeDM || (activeAdminConv ? '__admin__' + activeAdminConv : null));
      if (activeKey) {
        sessionStorage.removeItem('chatScroll_' + activeKey);
        sessionStorage.removeItem('chatScrollHeight_' + activeKey);
        sessionStorage.removeItem('chatScrollAtBottom_' + activeKey);
      }

      // Reset scroll tracking flags
      userScrolledUp = false;
      shouldAutoScroll = true;
      programmaticBottomLockUntil = performance.now() + 700;
      clearFirstLoadScrollTimers();

      // If user is already touching or holding the screen, do not force jump to bottom
      if (isTouchDown || window.isTouchDown) {
        programmaticBottomLockUntil = 0;
        chatFullyLoaded = true;
        return;
      }

      // Immediately jump to the latest chat at the bottom
      scrollToBottom(true, true, true);
      
      // Double-rAF ensures browser paint and subpixel reflows are completely settled
      requestAnimationFrame(function() {
        if (!isTouchDown && !window.isTouchDown && !userScrolledUp && !window.replyJumpActive) {
          chatBox.scrollTop = chatBox.scrollHeight;
          hideScrollIndicator();
        }
        requestAnimationFrame(function() {
          if (!isTouchDown && !window.isTouchDown && !userScrolledUp && !window.replyJumpActive) {
            chatBox.scrollTop = chatBox.scrollHeight;
            hideScrollIndicator();
          }
        });
      });

      // Short safety passes for mobile sidebar transitions, font/emoji reflows, and initial image decode
      [80, 200, 450].forEach(function(delayMs) {
        firstLoadScrollTimers.push(setTimeout(function() {
          if (!userScrolledUp && shouldAutoScroll && !isTouchDown && !window.isTouchDown && !isUserScrollingOrTouching && !window.isUserScrollingOrTouching && !window.replyJumpActive) {
            chatBox.scrollTop = chatBox.scrollHeight;
            hideScrollIndicator();
          }
        }, delayMs));
      });

      hideScrollIndicator();
      chatFullyLoaded = true;
      if (!skipMarkRead && activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
        markRead(activeDM);
      }
    }

    const scrollIndicatorText = document.getElementById('scrollIndicatorText');
    const unreadBadge = document.getElementById('unreadBadge');

    function isMobileVirtualKeyboardActive() {
      const isTouch = (typeof isMobileViewport === 'function' ? isMobileViewport() : false) ||
                      (window.matchMedia && window.matchMedia('(hover: none) and (pointer: coarse)').matches);
      return isTouch && document.activeElement === messageInput;
    }

    function showScrollIndicator(newCount = 0) {
      if (!chatBox) return;
      if (!window.replyJumpActive && (!chatFullyLoaded || isMobileVirtualKeyboardActive())) {
        hideScrollIndicator();
        return;
      }

      const viewingOlder = (isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder)) || window.replyJumpActive;

      const distance = chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight;
      if (!viewingOlder && distance <= 100 && newCount === 0) {
        hideScrollIndicator();
        return;
      }

      if (newCount > 0) {
        unreadCount += newCount;
        unreadBadge.textContent = unreadCount > 99 ? '99+' : unreadCount;
        scrollIndicatorText.textContent = unreadCount === 1 ? 'new message' : 'new messages';
        scrollIndicator.classList.add('has-unread');
      } else if (unreadCount === 0) {
        scrollIndicator.classList.remove('has-unread');
        unreadBadge.textContent = '';
        scrollIndicatorText.textContent = 'Go to bottom';
      }

      if (viewingOlder || distance > 150 || scrollIndicator.classList.contains('has-unread')) {
        scrollIndicator.classList.add('visible');
      } else {
        scrollIndicator.classList.remove('visible');
      }
    }

    function hideScrollIndicator(force = false) {
      if (window.replyJumpActive && !force) return;
      scrollIndicator.classList.remove('visible', 'has-unread');
      unreadCount = 0;
      unreadBadge.textContent = '';
      scrollIndicatorText.textContent = 'Go to bottom';
    }
    
    function logout() {
      showLogoutModal();
    }

    function showLogoutModal() {
      if (!logoutModal) return;
      logoutModal.classList.add('active');
      logoutModal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      setTimeout(() => logoutConfirmBtn && logoutConfirmBtn.focus(), 150);
    }

    function closeLogoutModal() {
      if (!logoutModal) return;
      logoutModal.classList.remove('active');
      logoutModal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }


    // Logout modal buttons
    if (logoutConfirmBtn) {
      logoutConfirmBtn.addEventListener('click', function () {
        window.location.href = 'logout.php';
      });
    }
    if (logoutCancelBtn) {
      logoutCancelBtn.addEventListener('click', function () {
        closeLogoutModal();
      });
    }

    let clickTimeout = null;
    // Event delegation to smoothly toggle timestamp on click
    chatBox.addEventListener('click', function (e) {
      // Suppress the synthetic 'click' that the browser generates after a
      // long-press — the flag is set in the long-press timer and consumed
      // (reset) in the document-level click handler below, so it is still
      // true here when the synthetic click bubbles up through chatBox.
      if (longPressJustFired) return;

      if (e.target.closest('.read-more-link')) {
        return;
      }
      if (e.target.closest('a') && !e.target.closest('a').querySelector('img') && !e.target.closest('.message-media')) {
        return;
      }
      const bubble = e.target.closest('.message-bubble, .message-media');
      if (!bubble) return;

      // Image/audio messages always show their timestamp permanently —
      // clicking the image should never hide it, so skip the toggle entirely.
      if (bubble.classList.contains('message-media')) return;

      if (clickTimeout) {
        clearTimeout(clickTimeout);
        clickTimeout = null;
        return;
      }

      clickTimeout = setTimeout(function () {
        clickTimeout = null;
        const wrapper = bubble.closest('.bubble-wrapper');
        if (!wrapper) return;
        const container = wrapper.closest('.message-container');
        const timestamp = wrapper.querySelector('.message-click-timestamp');
        if (timestamp) {
          const wasAtBottomBeforeToggle = (typeof isAtBottom === 'function') ? isAtBottom() : false;
          timestamp.classList.toggle('show-timestamp');
          if (wasAtBottomBeforeToggle && chatBox && !userScrolledUp) {
            chatBox.scrollTop = chatBox.scrollHeight;
          }
          if (typeof syncHoverReplyBtnPosition === 'function') {
            syncHoverReplyBtnPosition(container, 360, wasAtBottomBeforeToggle);
          }
        }
      }, 250);
    });

    function isMessageEditWindowExpired(container) {
      if (!container) return false;
      const createdAtRaw = container.getAttribute('data-created-at');
      if (!createdAtRaw) return false;
      let createdTime = NaN;
      if (createdAtRaw.includes('T')) {
        createdTime = new Date(createdAtRaw).getTime();
      } else {
        // From server timestamp (Asia/Manila UTC+8)
        const normalized = createdAtRaw.replace(' ', 'T') + '+08:00';
        createdTime = new Date(normalized).getTime();
      }
      if (!isNaN(createdTime)) {
        return (Date.now() - createdTime) / 1000 > 120;
      }
      return false;
    }

    // Handler to open edit mode for a message container
    function triggerEditForContainer(container) {
      if (!container || !container.classList.contains('sent')) return; // only edit messages sent by you
      
      const msgId = container.getAttribute('data-msg-id');
      if (!msgId) return;

      // 3-edit limit check
      const currentEditCount = parseInt(container.getAttribute('data-edit-count') || '0', 10);
      if (currentEditCount >= 3) {
        showEditLimitModal();
        return;
      }

      // 2-minute edit limit check
      if (isMessageEditWindowExpired(container)) {
        showEditExpiredModal();
        return;
      }

      // Ensure it is a text message, not an upload
      const contentEl = container.querySelector('.message-bubble .message-content');
      if (!contentEl) return;
      
      // If it contains a real attachment (like an anchor link or uploaded image or audio), do not edit.
      // Exclude img.reply-quote-image so messages replying to an image can still be edited!
      const bubbleWrapperEl = container.querySelector('.bubble-wrapper');
      const hasRealAttachment = container.querySelector('.message-media, .chat-attachment-container') ||
                                contentEl.querySelector('a') ||
                                (bubbleWrapperEl && bubbleWrapperEl.querySelector('img:not(.reply-quote-image), audio, video'));
      if (hasRealAttachment) {
        return;
      }
      
      // Use the original full message when this bubble was truncated by the
      // "Read More..." feature — contentEl.textContent at this point would
      // otherwise include the truncated preview plus the "Read More..." label
      // itself, which must never end up inside the edit box.
      const text = (contentEl.dataset.fullText || contentEl.textContent).trim();
      messageInput.value = text;
      editingMsgId = msgId;

      // messageInput.value is set programmatically here, so no 'input'
      // event fires — renderMentionHighlight() (app-part1.js) never runs
      // and #messageInputHighlight (the layer that actually paints the
      // visible text, since #messageInput itself is color:transparent)
      // stays stale/empty. Without this call the edited text is invisible,
      // blending into the input background until the user types a key.
      if (typeof renderMentionHighlight === 'function') renderMentionHighlight();

      // Show X cancel button
      showEditBanner(msgId);

      // Auto-grow textarea to fit the text
      messageInput.style.height = 'auto';
      messageInput.style.height = messageInput.scrollHeight + 'px';

      // Scroll to bottom so the input is always visible
      shouldAutoScroll = true;
      userScrolledUp = false;
      scrollToBottom(true, true);

      messageInput.focus({ preventScroll: true });
    }

    // Event delegation for double click to edit chat message
    chatBox.addEventListener('dblclick', function (e) {
      if (longPressJustFired) return;
      const container = e.target.closest('.message-container.sent');
      if (!container) return;
      if (e.target.closest('.reply-quote, .read-more-link')) return;
      triggerEditForContainer(container);
    });

    // Mobile double-tap on message bubble to edit
    let lastMsgTapTime = 0;
    let lastMsgTapContainer = null;
    let lastMsgTapX = 0;
    let lastMsgTapY = 0;
    let msgTouchStartTime = 0;
    let msgTouchStartX = 0;
    let msgTouchStartY = 0;
    let msgTouchMoved = false;

    chatBox.addEventListener('touchstart', function (e) {
      if (e.touches.length !== 1) {
        msgTouchMoved = true;
        return;
      }
      msgTouchStartTime = Date.now();
      msgTouchStartX = e.touches[0].clientX;
      msgTouchStartY = e.touches[0].clientY;
      msgTouchMoved = false;
    }, { passive: true });

    chatBox.addEventListener('touchmove', function (e) {
      if (msgTouchMoved || e.touches.length !== 1) return;
      if (Math.hypot(e.touches[0].clientX - msgTouchStartX, e.touches[0].clientY - msgTouchStartY) > 12) {
        msgTouchMoved = true;
        lastMsgTapTime = 0;
        lastMsgTapContainer = null;
      }
    }, { passive: true });

    chatBox.addEventListener('touchcancel', function () {
      lastMsgTapTime = 0;
      lastMsgTapContainer = null;
      msgTouchMoved = false;
    }, { passive: true });

    chatBox.addEventListener('touchend', function (e) {
      if (e.changedTouches.length !== 1) return;
      // Never treat a long-press, swipe, drag, or slow press as a tap for double-tap edit
      if (longPressJustFired || swipeLocked || msgTouchMoved || (Date.now() - msgTouchStartTime) > 250) {
        lastMsgTapTime = 0;
        lastMsgTapContainer = null;
        return;
      }

      const touch = e.changedTouches[0];
      const container = e.target.closest('.message-container.sent');
      if (!container) {
        lastMsgTapTime = 0;
        lastMsgTapContainer = null;
        return;
      }

      // Do not trigger edit if tapped directly on a link, reply quote, reaction badge, or media
      if (e.target.closest('a, .reply-quote, .reaction-badge, .reaction-picker-btn, .msg-reactions-pill, .msg-reactions, .read-more-link, .chat-viewable-image')) {
        lastMsgTapTime = 0;
        lastMsgTapContainer = null;
        return;
      }

      const now = Date.now();
      const dist = Math.hypot(touch.clientX - lastMsgTapX, touch.clientY - lastMsgTapY);

      if (now - lastMsgTapTime < 350 && container === lastMsgTapContainer && dist < 30) {
        e.preventDefault();
        lastMsgTapTime = 0;
        lastMsgTapContainer = null;
        triggerEditForContainer(container);
      } else {
        lastMsgTapTime = now;
        lastMsgTapContainer = container;
        lastMsgTapX = touch.clientX;
        lastMsgTapY = touch.clientY;
      }
    }, { passive: false });

    // Click on a reply quote (text quote or image quote): scroll to original quoted message and blink it AFTER arrival.
    // Uses IntersectionObserver so the blink fires only once the target is truly visible.
    // WeakMap tracks the active remove-timer per element so rapid clicks always restart cleanly.
    const blinkTimers = new WeakMap();

    // Cleans up any pending blink state for a given element (observer + timers).
    // activeScrollObservers maps element → { observer, safetyTimer, fired } so a
    // new click cancels any in-flight scroll+observe cycle for the same element.
    const activeScrollObservers = new WeakMap();

    function triggerBlinkOn(el) {
      // Cancel any pending remove-timer from a previous blink on this element
      const prev = blinkTimers.get(el);
      if (prev) clearTimeout(prev);

      el.classList.remove('reply-target-blink');
      void el.offsetWidth; // force reflow so animation restarts
      el.classList.add('reply-target-blink');

      const t = setTimeout(function() {
        el.classList.remove('reply-target-blink');
        blinkTimers.delete(el);
      }, 1400);
      blinkTimers.set(el, t);
    }

    function cancelScrollObserve(el) {
      const state = activeScrollObservers.get(el);
      if (!state) return;
      state.fired = true;                    // prevent late IO/safety callbacks
      if (state.safetyTimer) clearTimeout(state.safetyTimer);
      try { state.observer.disconnect(); } catch (_) {}
      activeScrollObservers.delete(el);
    }

    // Scroll chatBox to the target element then blink it once it's visible.
    function scrollAndBlinkTarget(targetMsg) {
      cancelScrollObserve(targetMsg);

      window.replyJumpActive = true;
      shouldAutoScroll = false;
      userScrolledUp   = true;

      const chatRect   = chatBox.getBoundingClientRect();
      const targetRect = targetMsg.getBoundingClientRect();
      const isVisible  =
        targetRect.top    >= chatRect.top    + 40 &&
        targetRect.bottom <= chatRect.bottom - 40;

      if (isVisible) {
        triggerBlinkOn(targetMsg);
        showScrollIndicator(0);
        return;
      }

      const state = { observer: null, safetyTimer: null, fired: false };
      activeScrollObservers.set(targetMsg, state);

      const finish = function() {
        if (state.fired) return;
        state.fired = true;
        try { state.observer.disconnect(); } catch (_) {}
        if (state.safetyTimer) clearTimeout(state.safetyTimer);
        activeScrollObservers.delete(targetMsg);
        triggerBlinkOn(targetMsg);
        showScrollIndicator(0);
      };

      state.observer = new IntersectionObserver(function(entries) {
        if (entries[0].isIntersecting) finish();
      }, {
        root: chatBox,
        threshold: 0.35
      });

      state.observer.observe(targetMsg);
      state.safetyTimer = setTimeout(finish, 900);
      targetMsg.scrollIntoView({ behavior: 'smooth', block: 'center' });

      // Always show the down arrow right away
      showScrollIndicator(0);
    }

    // Build the URL for an around_uuid jump fetch based on which chat type is active.
    function buildAroundUuidUrl(aroundUuid) {
      const limit = typeof BACKREAD_BATCH !== 'undefined' ? BACKREAD_BATCH : 50;
      if (activeAdminConv) {
        return 'load_dm_admin.php?conv_id=' + encodeURIComponent(activeAdminConv)
             + '&around_uuid=' + encodeURIComponent(aroundUuid)
             + '&limit=' + limit;
      }
      if (isGlobalChat) {
        const convId = (typeof getActiveChannelConvId === 'function')
          ? getActiveChannelConvId()
          : (window.activeChannel === 'office' && window.currentOfficeInfo && window.currentOfficeInfo.conv_id
              ? window.currentOfficeInfo.conv_id
              : 'global');
        return 'load.php?around_uuid=' + encodeURIComponent(aroundUuid)
             + '&conv_id=' + encodeURIComponent(convId)
             + '&limit=' + limit;
      }
      if (activeDM && activeDMAccountId) {
        return 'load_dm.php?target_id=' + encodeURIComponent(activeDMAccountId)
             + '&target_user=' + encodeURIComponent(activeDM)
             + '&around_uuid=' + encodeURIComponent(aroundUuid)
             + '&limit=' + limit;
      }
      return null;
    }

    // Replace the current chat window with a jump-fetched batch, then scroll+blink.
    // Returns false if a fetch cannot be made (no active chat), true otherwise.
    let jumpFetchInFlight = false;
    function jumpToUnloadedMessage(aroundUuid) {
      if (jumpFetchInFlight) return;
      const url = buildAroundUuidUrl(aroundUuid);
      if (!url) return;

      jumpFetchInFlight = true;
      const xhr = new XMLHttpRequest();
      xhr.open('GET', url, true);
      xhr.onload = function() {
        jumpFetchInFlight = false;
        if (this.status !== 200) return;
        let data;
        try {
          let rawText = (this.responseText || '').trim();
          const firstBrace = rawText.indexOf('{');
          const lastBrace = rawText.lastIndexOf('}');
          if (firstBrace !== -1 && lastBrace !== -1 && lastBrace >= firstBrace) {
            rawText = rawText.substring(firstBrace, lastBrace + 1);
          }
          data = JSON.parse(rawText);
        } catch(e) { return; }
        const newHtml = data.html || '';
        if (!newHtml.trim()) return;

        // Replace current chat window content (keep sending-overlay placeholders)
        const sendingPlaceholders = Array.from(chatBox.querySelectorAll('[data-sending-uid],[data-upload-uid]'));
        chatBox.querySelectorAll('.message-container, .seen-indicator, .empty-chat, #noChatSelectedState, #loadOlderBtn, #noMoreOlderNotice').forEach(el => el.remove());

        const temp = document.createElement('div');
        temp.innerHTML = newHtml;
        const newItems = Array.from(temp.querySelectorAll('.message-container, .empty-chat'));
        const frag = document.createDocumentFragment();
        newItems.forEach(el => frag.appendChild(el));
        // Insert before any pending sending placeholders
        const firstPlaceholder = sendingPlaceholders.find(el => chatBox.contains(el));
        if (firstPlaceholder) {
          chatBox.insertBefore(frag, firstPlaceholder);
        } else {
          chatBox.appendChild(frag);
        }

        // Update pagination state so load-older still works from this new window
        const cursor = data.nextCursor || '';
        if (activeAdminConv) {
          if (typeof adminConvCursor !== 'undefined')  adminConvCursor  = cursor;
          if (typeof adminConvHasMore !== 'undefined') adminConvHasMore = data.hasMore || false;
          if (typeof adminConvViewingOlder !== 'undefined') adminConvViewingOlder = true;
        } else if (isGlobalChat) {
          gcCursor       = cursor;
          gcHasMore      = data.hasMore || false;
          gcViewingOlder = true;
        } else if (activeDM) {
          if (typeof dmCursor !== 'undefined')       dmCursor       = cursor;
          if (typeof dmHasMore !== 'undefined')      dmHasMore      = data.hasMore || false;
          if (typeof dmViewingOlder !== 'undefined') dmViewingOlder = true;
        }

        shouldAutoScroll = false;
        userScrolledUp   = true;

        if (data.hasMore) {
          if (!document.getElementById('loadOlderBtn')) insertLoadOlderBtn();
        } else {
          showNoMoreOlderNotice();
        }

        applyAdminBadges();
        applyEmojiOnly();
        attachImageLoadListeners();

        // Always show the arrow down / "Go to bottom" button since we are now in an older message window
        showScrollIndicator(0);

        // Now scroll+blink the target
        const targetMsg = chatBox.querySelector(`.message-container[data-msg-id="${aroundUuid}"]`);
        if (targetMsg) {
          // Use rAF so the DOM has been painted before we measure positions
          requestAnimationFrame(function() {
            scrollAndBlinkTarget(targetMsg);
            showScrollIndicator(0);
          });
        } else {
          showScrollIndicator(0);
        }
      };
      xhr.onerror = function() { jumpFetchInFlight = false; };
      xhr.send();
    }

    chatBox.addEventListener('click', function(e) {
      if (typeof longPressJustFired !== 'undefined' && longPressJustFired) return;
      const rq = e.target.closest('.reply-quote[data-reply-to]');
      if (!rq) return;

      const replyToMsgId = rq.getAttribute('data-reply-to');
      if (!replyToMsgId) return;

      e.preventDefault();
      e.stopPropagation();

      window.replyJumpActive = true;
      const targetMsg = chatBox.querySelector(`.message-container[data-msg-id="${replyToMsgId}"]`);
      if (targetMsg) {
        // Message is in the DOM — scroll+blink in place
        scrollAndBlinkTarget(targetMsg);
        showScrollIndicator(0);
      } else {
        // Message not loaded yet — fetch a window centred on it
        jumpToUnloadedMessage(replyToMsgId);
      }
    });

    // X cancel-edit button
    const cancelEditXBtn = document.getElementById('cancelEditXBtn');
    if (cancelEditXBtn) {
      cancelEditXBtn.addEventListener('click', () => {
        hideEditBanner();
        resetMessageInputVisualState();
        messageInput.style.height = 'auto';
      });
    }

    // ── Reply-to-message ────────────────────────────────────────────────
    // Two ways to start a reply: swiping a message right on mobile, or
    // clicking the floating arrow button that appears when hovering a
    // message on desktop. Both funnel into openReplyForContainer(), which
    // shows the "Replying to: ..." bubble above the input. On send, the
    // quoted snippet is folded into the outgoing message text.
    const REPLY_ICON_SVG = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M10 9V5l-7 7 7 7v-4.1c5 0 8.5 1.1 11 3.6-1-5-4-10-11-11z"/></svg>';

    const replyBanner        = document.getElementById('replyBanner');
    const replyBannerSnippet = document.getElementById('replyBannerSnippet');
    const replyBannerCancel  = document.getElementById('replyBannerCancel');

    let replyState = null; // { msgId, snippet }

    function truncateForReply(text, max) {
      text = (text || '').replace(/\s+/g, ' ').trim();
      if (text.length <= max) return text;
      return text.slice(0, max).trim() + '...';
    }

    // Pulls the best available text out of a message row for quoting.
    // For image messages, returns 'image:filename' so the rendered reply-quote
    // in chat can show a thumbnail overlay, while the reply banner stays plain text.
    function getReplySnippet(container) {
      const dtsCard = container.querySelector('.dts-tx-card');
      if (dtsCard) {
        const numEl = dtsCard.querySelector('.dts-tx-card-number');
        const txLabel = (numEl && numEl.textContent.trim()) || dtsCard.getAttribute('data-dts-tx-id') || '';
        return txLabel ? ('Transaction ' + txLabel) : 'Shared Transaction';
      }
      const contentEl = container.querySelector('.message-bubble .message-content');
      if (contentEl) {
        let text = contentEl.dataset.fullText || '';
        if (!text) {
          const clone = contentEl.cloneNode(true);
          const rm = clone.querySelector('.read-more-link');
          if (rm) rm.remove();
          text = clone.textContent || '';
        }
        text = text.trim();
        if (text) return text;
      }
      // Check for an image inside .message-media or .message-content
      const img = container.querySelector('.message-media img.chat-viewable-image, .message-content img.chat-viewable-image');
      if (img) {
        const src = img.getAttribute('data-full-src') || img.getAttribute('src') || '';
        const filename = src.split('/').filter(Boolean).pop();
        if (filename) return 'image:' + filename;
        return 'image:';
      }
      if (container.querySelector('.message-media')) return 'Attachment';
      return '';
    }

    function showReplyBanner(snippet) {
      if (!replyBanner || !replyBannerSnippet) return;
      // Image replies show 'Attachment' in the banner — the actual chat
      // history will render the thumbnail overlay instead.
      const displayText = (snippet && snippet.startsWith('image:')) ? 'Attachment' : snippet;
      replyBannerSnippet.textContent = truncateForReply(displayText, 60) || 'message';
      if (typeof window.renderEmojiMartInElement === 'function') {
        delete replyBannerSnippet.dataset.emRendered;
        window.renderEmojiMartInElement(replyBannerSnippet);
      }
      replyBanner.classList.add('active');
    }

    function hideReplyBanner() {
      replyState = null;
      if (replyBanner) replyBanner.classList.remove('active');
    }

    function isWarningContainer(container) {
      if (!container) return false;
      if (container.classList.contains('user-moved')) return true;
      if (container.querySelector('.message-bubble > .no-image-note, .message-bubble .message-content.no-image-note, .message-bubble .no-image-note')) return true;
      if (container.querySelector('.chat-image-lazy-load, .chat-image-broken')) return true;
      return false;
    }

    function canReplyToContainer(container) {
      if (!container) return false;
      if (isAdminAllChatsView || activeAdminConv) return false;
      if (container.hasAttribute('data-sending-uid') || container.hasAttribute('data-upload-uid')) return false;
      if (container.classList.contains('user-moved')) return false;
      if (container.querySelector('.message-bubble > .no-image-note, .message-bubble .message-content.no-image-note, .message-bubble .no-image-note')) return false;

      // Disallow replying to unloaded images ("Load image") and unavailable images (broken image placeholder)
      if (container.querySelector('.chat-image-lazy-load, .chat-image-broken')) return false;

      // If container has media, ensure it does not contain any unloaded or broken elements
      const media = container.querySelector('.message-media');
      if (media && media.querySelector('.chat-image-lazy-load, .chat-image-broken')) return false;

      return !!container.getAttribute('data-msg-id');
    }

    function openReplyForContainer(container) {
      if (!canReplyToContainer(container)) return;
      const snippet = getReplySnippet(container);
      replyState = {
        msgId: container.getAttribute('data-msg-id') || '',
        snippet: snippet
      };
      showReplyBanner(snippet);
      messageInput.focus({ preventScroll: true });
    }

    if (replyBannerCancel) {
      replyBannerCancel.addEventListener('click', hideReplyBanner);
    }

    // ── Desktop: floating hover reply button ───────────────────────────
    const hoverReplyBtn = document.createElement('button');
    hoverReplyBtn.type = 'button';
    hoverReplyBtn.id = 'hoverReplyBtn';
    hoverReplyBtn.title = 'Reply';
    hoverReplyBtn.setAttribute('aria-label', 'Reply');
    hoverReplyBtn.innerHTML = REPLY_ICON_SVG;
    document.body.appendChild(hoverReplyBtn);

    let hoveredReplyContainer = null;
    let hoverReplyHideTimer = null;
    let hoverReplySyncRafId = null;

    function syncHoverReplyBtnPosition(targetContainer, durationMs = 360, keepAtBottom = false) {
      if (hoverReplySyncRafId !== null) {
        cancelAnimationFrame(hoverReplySyncRafId);
        hoverReplySyncRafId = null;
      }
      const startTime = performance.now();
      function step(now) {
        if (keepAtBottom && chatBox && !userScrolledUp && !(isTouchDown || window.isTouchDown)) {
          chatBox.scrollTop = chatBox.scrollHeight;
        }
        const activeContainer = hoveredReplyContainer || (
          targetContainer && targetContainer.matches && targetContainer.matches(':hover') ? targetContainer : null
        );
        if (activeContainer && activeContainer.isConnected && (hoverReplyBtn.classList.contains('visible') || activeContainer.matches(':hover'))) {
          positionHoverReplyBtn(activeContainer);
        }
        if (now - startTime < durationMs) {
          hoverReplySyncRafId = requestAnimationFrame(step);
        } else {
          hoverReplySyncRafId = null;
        }
      }
      hoverReplySyncRafId = requestAnimationFrame(step);
    }
    window.syncHoverReplyBtnPosition = syncHoverReplyBtnPosition;

    window.addEventListener('resize', function() {
      if (hoveredReplyContainer && hoveredReplyContainer.isConnected && hoverReplyBtn.classList.contains('visible')) {
        positionHoverReplyBtn(hoveredReplyContainer);
      }
    }, { passive: true });

    function positionHoverReplyBtn(container) {
      if (!canReplyToContainer(container) || !chatBox) {
        hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
        return;
      }
      // Match both text bubbles and image/audio media containers
      const bubble = container.querySelector('.message-bubble, .message-media');
      if (!bubble) return;

      const rect = bubble.getBoundingClientRect();
      const chatBoxRect = chatBox.getBoundingClientRect();
      const headerEl = document.querySelector('.header');
      const headerBottom = headerEl ? headerEl.getBoundingClientRect().bottom : chatBoxRect.top;
      const topBoundary = Math.max(chatBoxRect.top, headerBottom);
      const bottomBoundary = chatBoxRect.bottom;

      // If the chat message is NOT fully visible in the viewport (scrolled under header or cut off at bottom),
      // do not show the hover reply button at all
      if (rect.top < topBoundary || rect.bottom > bottomBoundary) {
        hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
        return;
      }

      const isSent = container.classList.contains('sent');
      const top = rect.top + rect.height / 2 - 15; // center on bubble, btn is 30px tall

      // Guard: reply button must strictly stay within visible chat boundaries and never overlap header or input area
      if (top < topBoundary + 4 || (top + 30) > bottomBoundary - 4) {
        hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
        return;
      }

      // Sent bubbles sit on the right — put the button just to their left.
      // Received bubbles sit on the left — put the button just to their right.
      const left = isSent ? (rect.left - 36) : (rect.right + 6);

      // Horizontal boundary guard
      if (left < chatBoxRect.left || (left + 30) > chatBoxRect.right) {
        hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
        return;
      }

      hoverReplyBtn.style.top = top + 'px';
      hoverReplyBtn.style.left = left + 'px';
      hoverReplyBtn.classList.add('visible');
      hoveredReplyContainer = container;
    }

    function scheduleHideHoverReplyBtn() {
      clearTimeout(hoverReplyHideTimer);
      hoverReplyHideTimer = setTimeout(function() {
        hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
      }, 150);
    }

    function cancelHideHoverReplyBtn() {
      clearTimeout(hoverReplyHideTimer);
    }

    chatBox.addEventListener('mouseover', function(e) {
      // Admin spy mode is read-only — never offer the reply button there.
      if (isAdminAllChatsView || activeAdminConv) return;
      const container = e.target.closest('.message-container[data-msg-id]');
      if (!container || !canReplyToContainer(container)) return;
      cancelHideHoverReplyBtn();
      positionHoverReplyBtn(container);
    });

    chatBox.addEventListener('mouseout', function(e) {
      const toEl = e.relatedTarget;
      if (toEl && toEl.closest && (toEl.closest('.message-container') || toEl.id === 'hoverReplyBtn')) return;
      scheduleHideHoverReplyBtn();
    });

    chatBox.addEventListener('scroll', function() {
      hoverReplyBtn.classList.remove('visible');
      hoveredReplyContainer = null;
    }, { passive: true });

    hoverReplyBtn.addEventListener('mouseenter', cancelHideHoverReplyBtn);
    hoverReplyBtn.addEventListener('mouseleave', scheduleHideHoverReplyBtn);
    hoverReplyBtn.addEventListener('click', function() {
      // Admin spy mode is read-only — never allow replying from here.
      if ((isAdminAllChatsView || activeAdminConv) ) {
        hoverReplyBtn.classList.remove('visible');
        hoveredReplyContainer = null;
        return;
      }
      if (hoveredReplyContainer) openReplyForContainer(hoveredReplyContainer);
      hoverReplyBtn.classList.remove('visible');
      hoveredReplyContainer = null;
    });

    // ── Mobile: swipe-to-reply ──────────────────────────────────────────
    const SWIPE_REPLY_TRIGGER_PX = 56;
    const SWIPE_REPLY_MAX_PX = 72;

    let swipeContainer = null;
    let swipeAvatarEl = null;
    let swipeBubbleWrapEl = null;
    let swipeIconEl = null;
    let swipeStartX = 0;
    let swipeStartY = 0;
    let swipeDx = 0;
    let swipeLocked = false;   // true once we've committed to a horizontal swipe gesture
    let swipeRejected = false; // true once we've decided this is a vertical scroll, not a swipe

    function resetSwipeVisual() {
      if (swipeAvatarEl) {
        swipeAvatarEl.style.transition = 'transform 0.2s ease';
        swipeAvatarEl.style.transform = '';
      }
      if (swipeBubbleWrapEl) {
        swipeBubbleWrapEl.style.transition = 'transform 0.2s ease';
        swipeBubbleWrapEl.style.transform = '';
      }
      if (swipeIconEl) {
        const iconToRemove = swipeIconEl;
        iconToRemove.style.opacity = '0';
        setTimeout(function() { iconToRemove.remove(); }, 200);
      }
      swipeContainer = null;
      swipeAvatarEl = null;
      swipeBubbleWrapEl = null;
      swipeIconEl = null;
      swipeDx = 0;
      swipeLocked = false;
      swipeRejected = false;
    }

    chatBox.addEventListener('touchstart', function(e) {
      if (e.touches.length !== 1) return;
      // Admin spy mode is read-only — never start a swipe-to-reply gesture
      // there. Mirrors the same guard already on the desktop hover-reply
      // button above (mouseover/click); this touch path was missing it.
      if (isAdminAllChatsView || activeAdminConv) return;
      const container = e.target.closest('.message-container[data-msg-id]');
      if (!container || !canReplyToContainer(container)) return;

      swipeContainer = container;
      swipeAvatarEl = container.querySelector('.message-avatar');
      swipeBubbleWrapEl = container.querySelector('.bubble-wrapper');
      if (swipeAvatarEl) swipeAvatarEl.style.transition = 'none';
      if (swipeBubbleWrapEl) swipeBubbleWrapEl.style.transition = 'none';
      swipeStartX = e.touches[0].clientX;
      swipeStartY = e.touches[0].clientY;
      swipeDx = 0;
      swipeLocked = false;
      swipeRejected = false;
    }, { passive: true });

    chatBox.addEventListener('touchmove', function(e) {
      if (!swipeContainer || swipeRejected || e.touches.length !== 1) return;

      const dx = e.touches[0].clientX - swipeStartX;
      const dy = e.touches[0].clientY - swipeStartY;
      const isSent = swipeContainer.classList.contains('sent');

      if (!swipeLocked) {
        // Wait until gesture is clearly horizontal before claiming it
        if (Math.abs(dx) < 10 && Math.abs(dy) < 10) return;

        // For received messages: only allow right swipe (dx > 0)
        // For sent messages:     only allow left  swipe (dx < 0)
        const wrongDirection = isSent ? dx >= 0 : dx <= 0;
        if (Math.abs(dy) >= Math.abs(dx) || wrongDirection) {
          swipeRejected = true;
          return;
        }
        swipeLocked = true;
        if (typeof longPressTimer !== 'undefined' && longPressTimer) {
          clearTimeout(longPressTimer);
          longPressTimer = null;
        }
        if (swipeAvatarEl) swipeAvatarEl.style.transition = 'none';
        if (swipeBubbleWrapEl) swipeBubbleWrapEl.style.transition = 'none';

        swipeIconEl = document.createElement('div');
        swipeIconEl.className = 'reply-swipe-icon';
        swipeIconEl.innerHTML = REPLY_ICON_SVG;
        swipeContainer.appendChild(swipeIconEl);

        // Position the icon so it lines up with the outer edge of the
        // sender/receiver's profile picture — computed dynamically from
        // the avatar's actual position so both swipe directions
        // (received: left-to-right, sent/self-reply: right-to-left)
        // reveal the arrow at the exact same spot relative to the avatar.
        const avatarEl = swipeContainer.querySelector('.message-avatar');
        if (avatarEl) {
          const cRect = swipeContainer.getBoundingClientRect();
          const aRect = avatarEl.getBoundingClientRect();
          if (isSent) {
            // Avatar sits on the right; align icon to the avatar's outer
            // (right) edge, i.e. the same gap the avatar itself has from
            // the container's right edge.
            const iconRight = Math.max(cRect.right - aRect.right, 0);
            swipeIconEl.style.left  = 'auto';
            swipeIconEl.style.right = iconRight + 'px';
          } else {
            // Avatar sits on the left; align icon to the avatar's outer
            // (left) edge, i.e. the same gap the avatar itself has from
            // the container's left edge.
            const iconLeft = Math.max(aRect.left - cRect.left, 0);
            swipeIconEl.style.right = 'auto';
            swipeIconEl.style.left  = iconLeft + 'px';
          }
        }
      }

      e.preventDefault(); // we own the gesture — stop the page from scrolling

      // Directional travel: sent swipes left (dx < 0), received swipes right (dx > 0).
      // Clamp to [0, SWIPE_REPLY_MAX_PX] so sliding back past start stops at 0 instead of flipping direction.
      const rawDirectionalDx = isSent ? -dx : dx;
      const clampedDx = Math.max(0, Math.min(rawDirectionalDx, SWIPE_REPLY_MAX_PX));
      swipeDx = clampedDx;

      const progress = clampedDx / SWIPE_REPLY_MAX_PX;
      const translate = isSent ? -clampedDx : clampedDx;
      if (swipeAvatarEl) swipeAvatarEl.style.transform = `translate3d(${translate}px, 0, 0)`;
      if (swipeBubbleWrapEl) swipeBubbleWrapEl.style.transform = `translate3d(${translate}px, 0, 0)`;
      if (swipeIconEl) {
        swipeIconEl.style.opacity = String(progress);
        swipeIconEl.style.transform = 'translateY(-50%) scale(' + (0.6 + 0.4 * progress) + ')';
      }
    }, { passive: false });

    function endSwipe() {
      if (!swipeContainer) return;
      // Redundant with the touchstart guard above, but covers the edge
      // case of spy mode being toggled on mid-gesture.
      if (swipeLocked && swipeDx >= SWIPE_REPLY_TRIGGER_PX && !isAdminAllChatsView && !activeAdminConv) {
        openReplyForContainer(swipeContainer);
      }
      resetSwipeVisual();
    }

    chatBox.addEventListener('touchend', endSwipe, { passive: true });
    chatBox.addEventListener('touchcancel', endSwipe, { passive: true });

    // ── Emoji Reactions ──────────────────────────────────────────────────
    // Long-press (mobile) or right-click (desktop) a message bubble/media to
    // open a small floating picker with the 3 allowed emoji. Tapping one
    // saves the reaction (messify_chat_reactions table, via react.php) and renders
    // it as a badge under the bubble. Tapping an existing badge is a
    // shortcut for the same emoji (re-tap removes it, same "one reaction
    // per user per message" rule as the picker). Keep this list in sync
    // with Reactions::ALLOWED in core/Reactions.php.
    const EMOJI_MART_SPRITESHEET_URL = 'assets/vendor/emoji-mart/apple-sheet-64.png';
    let _emojiMartCoordMap = null;
    let _emojiMartSheetCols = 61;
    let _emojiMartSheetRows = 61;

    function getEmojiMartCoordMap() {
      if (_emojiMartCoordMap) return _emojiMartCoordMap;
      _emojiMartCoordMap = new Map();
      const data = window.CHATIFY_EMOJI_MART_DATA;
      if (data && typeof data === 'object') {
        if (data.sheet && data.sheet.cols && data.sheet.rows) {
          _emojiMartSheetCols = Number(data.sheet.cols) || 61;
          _emojiMartSheetRows = Number(data.sheet.rows) || 61;
        }
        const emojis = data.emojis || {};
        Object.keys(emojis).forEach(function(id) {
          const item = emojis[id];
          if (!item || !Array.isArray(item.skins)) return;
          item.skins.forEach(function(skin) {
            if (!skin || typeof skin.native !== 'string') return;
            const coords = { x: Number(skin.x) || 0, y: Number(skin.y) || 0 };
            _emojiMartCoordMap.set(skin.native, coords);
            const stripped = skin.native.replace(/\uFE0F/g, '');
            if (stripped && !_emojiMartCoordMap.has(stripped)) {
              _emojiMartCoordMap.set(stripped, coords);
            }
          });
        });
      }
      return _emojiMartCoordMap;
    }

    window.createEmojiMartNode = function(rawEmoji, sizePx) {
      const size = Number(sizePx) || 20;
      const emoji = (rawEmoji === '❤') ? '❤️' : String(rawEmoji || '');
      const map = getEmojiMartCoordMap();
      const coords = map.get(emoji) || map.get(emoji.replace(/\uFE0F/g, ''));

      const span = document.createElement('span');
      if (!coords) {
        span.className = 'em-sprite-fallback';
        span.textContent = emoji;
        return span;
      }

      const cols = _emojiMartSheetCols;
      const rows = _emojiMartSheetRows;
      const posX = ((100 / (cols - 1)) * coords.x).toFixed(4);
      const posY = ((100 / (rows - 1)) * coords.y).toFixed(4);

      span.className = 'em-sprite-icon';
      span.setAttribute('role', 'img');
      span.setAttribute('aria-label', emoji);
      span.setAttribute('title', emoji);
      span.textContent = emoji;
      if (Number(sizePx) > 0) {
        span.style.width = size + 'px';
        span.style.height = size + 'px';
      }
      span.style.backgroundImage = "url('" + EMOJI_MART_SPRITESHEET_URL + "')";
      span.style.backgroundSize = (100 * cols) + '% ' + (100 * rows) + '%';
      span.style.backgroundPosition = posX + '% ' + posY + '%';
      span.style.backgroundRepeat = 'no-repeat';
      return span;
    };

    const DEFAULT_REACTION_EMOJIS = (Array.isArray(window.defaultReactionEmojis) && window.defaultReactionEmojis.length === 3)
      ? window.defaultReactionEmojis.slice()
      : ['😆', '❤️', '👍'];
    let REACTION_EMOJIS = (Array.isArray(window.currentUserReactionEmojis) && window.currentUserReactionEmojis.length === 3)
      ? window.currentUserReactionEmojis.slice()
      : DEFAULT_REACTION_EMOJIS.slice();
    const LONG_PRESS_MS = 280;
    const LONG_PRESS_MOVE_TOLERANCE = 10;

    const reactionPicker = document.createElement('div');
    reactionPicker.className = 'reaction-picker';
    reactionPicker.id = 'reactionPicker';

    function renderReactionPickerButtons() {
      reactionPicker.textContent = '';
      REACTION_EMOJIS.forEach(function(e) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'reaction-picker-btn';
        btn.setAttribute('data-emoji', e);
        btn.appendChild(window.createEmojiMartNode(e, 26));
        reactionPicker.appendChild(btn);
      });
      const copyBtn = document.createElement('button');
      copyBtn.type = 'button';
      copyBtn.className = 'rp-copy';
      copyBtn.setAttribute('aria-label', 'Copy message');
      copyBtn.innerHTML = '<svg class="rp-copy-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span class="rp-copy-label">Copy</span>';
      reactionPicker.appendChild(copyBtn);
    }
    renderReactionPickerButtons();
    document.body.appendChild(reactionPicker);

    window.getUserReactionEmojis = function() {
      return REACTION_EMOJIS.slice();
    };
    window.updateUserReactionEmojis = function(newEmojis) {
      if (!Array.isArray(newEmojis) || newEmojis.length !== 3) return;
      REACTION_EMOJIS = newEmojis.slice();
      window.currentUserReactionEmojis = REACTION_EMOJIS.slice();
      pickerDims = null;
      renderReactionPickerButtons();
    };

    let copyFeedbackTimeout = null;

    function resetRpCopyBtn() {
      if (copyFeedbackTimeout) {
        clearTimeout(copyFeedbackTimeout);
        copyFeedbackTimeout = null;
      }
      const copyBtn = reactionPicker.querySelector('.rp-copy');
      if (!copyBtn) return;
      const label = copyBtn.querySelector('.rp-copy-label');
      const icon = copyBtn.querySelector('.rp-copy-icon');
      if (label) label.textContent = 'Copy';
      copyBtn.style.color = '';
      if (icon) {
        icon.innerHTML = '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>';
        icon.style.stroke = '';
      }
    }

    let reactionPickerContainer = null; // the .message-container currently targeted
    let longPressTimer = null;
    let longPressAnchorEl = null;
    let longPressStartX = 0;
    let longPressStartY = 0;

    // ── Message Reactions Modal Plumbing ────────────────────────────────
    let reactionsModalEl = null;
    let reactionsModalData = null;
    let activeReactionFilter = 'all';

    function ensureReactionsModal() {
      if (reactionsModalEl) return reactionsModalEl;

      const modal = document.createElement('div');
      modal.id = 'reactionsModal';
      modal.className = 'reactions-modal-overlay';
      modal.innerHTML = 
        '<div class="reactions-modal-card" role="dialog" aria-modal="true" aria-labelledby="reactionsModalTitle">'
        + '  <div class="reactions-modal-header">'
        + '    <h3 class="reactions-modal-title" id="reactionsModalTitle">Reactions</h3>'
        + '    <button type="button" class="reactions-modal-close" id="closeReactionsModalBtn" aria-label="Close">&times;</button>'
        + '  </div>'
        + '  <div class="reactions-modal-tabs-wrapper">'
        + '    <div class="reactions-modal-tabs" id="reactionsModalTabs"></div>'
        + '  </div>'
        + '  <div class="reactions-modal-body" id="reactionsModalBody"></div>'
        + '</div>';

      document.body.appendChild(modal);
      reactionsModalEl = modal;

      const closeBtn = modal.querySelector('#closeReactionsModalBtn');
      if (closeBtn) {
        closeBtn.addEventListener('click', closeReactionsModal);
      }

      return modal;
    }

    function closeReactionsModal() {
      if (reactionsModalEl) {
        reactionsModalEl.classList.remove('visible');
        reactionsModalEl.classList.remove('active');
      }
    }

    function openReactionsModal(msgUuid) {
      const modal = ensureReactionsModal();
      const bodyEl = modal.querySelector('#reactionsModalBody');
      const tabsEl = modal.querySelector('#reactionsModalTabs');
      const indicatorEl = modal.querySelector('#reactionsTabIndicator');

      bodyEl.innerHTML = '<div class="reactions-loading"><div class="reactions-spinner"></div></div>';
      tabsEl.innerHTML = '';
      if (indicatorEl) indicatorEl.style.width = '0px';

      modal.classList.add('visible');
      modal.classList.add('active');

      fetch('get_reactions.php?msg_uuid=' + encodeURIComponent(msgUuid))
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (!data || !data.success) {
            bodyEl.innerHTML = '<div class="reactions-empty">Failed to load reactions.</div>';
            return;
          }
          reactionsModalData = data;
          renderReactionsModalContent('all');
        })
        .catch(function() {
          bodyEl.innerHTML = '<div class="reactions-empty">Error loading reactions.</div>';
        });
    }

    function renderReactionsModalContent(filterEmoji) {
      if (!reactionsModalEl || !reactionsModalData) return;
      activeReactionFilter = filterEmoji || 'all';

      const tabsEl = reactionsModalEl.querySelector('#reactionsModalTabs');
      const bodyEl = reactionsModalEl.querySelector('#reactionsModalBody');

      const reactions = reactionsModalData.reactions || [];
      const totalCount = reactionsModalData.total_count || reactions.length;
      const totalLabel = totalCount > 99 ? '99+' : totalCount;

      const emojiCounts = {};
      reactions.forEach(function(r) {
        const e = (r.emoji === '❤') ? '❤️' : r.emoji;
        emojiCounts[e] = (emojiCounts[e] || 0) + 1;
      });

      const tabEmojis = [];
      REACTION_EMOJIS.forEach(function(e) {
        if (emojiCounts[e] && tabEmojis.indexOf(e) === -1) {
          tabEmojis.push(e);
        }
      });
      Object.keys(emojiCounts).forEach(function(e) {
        if (tabEmojis.indexOf(e) === -1) {
          tabEmojis.push(e);
        }
      });

      tabsEl.textContent = '';
      const allBtn = document.createElement('button');
      allBtn.type = 'button';
      allBtn.className = 'reactions-tab' + (activeReactionFilter === 'all' ? ' active' : '');
      allBtn.setAttribute('data-filter', 'all');
      const allSpan = document.createElement('span');
      allSpan.textContent = 'All ' + totalLabel;
      allBtn.appendChild(allSpan);
      allBtn.addEventListener('click', function() {
        renderReactionsModalContent('all');
      });
      tabsEl.appendChild(allBtn);

      tabEmojis.forEach(function(e) {
        if (!emojiCounts[e]) return;
        const tabBtn = document.createElement('button');
        tabBtn.type = 'button';
        tabBtn.className = 'reactions-tab' + (activeReactionFilter === e ? ' active' : '');
        tabBtn.setAttribute('data-filter', e);
        const cntSpan = document.createElement('span');
        cntSpan.textContent = String(emojiCounts[e]);
        tabBtn.appendChild(window.createEmojiMartNode(e, 18));
        tabBtn.appendChild(cntSpan);
        tabBtn.addEventListener('click', function() {
          renderReactionsModalContent(e);
        });
        tabsEl.appendChild(tabBtn);
      });

      const filteredReactions = reactions.filter(function(r) {
        const e = (r.emoji === '❤') ? '❤️' : r.emoji;
        return activeReactionFilter === 'all' || e === activeReactionFilter;
      });

      if (filteredReactions.length === 0) {
        bodyEl.innerHTML = '<div class="reactions-empty">No reactions found.</div>';
        return;
      }

      bodyEl.textContent = '';
      filteredReactions.forEach(function(r) {
        const emoji = (r.emoji === '❤') ? '❤️' : r.emoji;
        const initials = ((r.first_name ? r.first_name[0] : '') + (r.last_name ? r.last_name[0] : '')).toUpperCase() || '??';

        const itemEl = document.createElement('div');
        itemEl.className = 'reaction-user-item';
        itemEl.setAttribute('data-account-id', String(r.account_id || 0));

        const avatarEl = document.createElement('div');
        avatarEl.className = 'reaction-user-avatar';
        if (r.avatar_url) {
          const img = document.createElement('img');
          img.src = r.avatar_url;
          img.className = 'avatar-img';
          img.alt = '';
          img.loading = 'lazy';
          img.referrerPolicy = 'no-referrer';
          avatarEl.appendChild(img);
        } else {
          avatarEl.textContent = initials;
        }

        const infoEl = document.createElement('div');
        infoEl.className = 'reaction-user-info';
        const nameEl = document.createElement('div');
        nameEl.className = 'reaction-user-name';
        nameEl.textContent = r.full_name || '';
        infoEl.appendChild(nameEl);

        const emojiWrapEl = document.createElement('div');
        emojiWrapEl.className = 'reaction-user-emoji';
        emojiWrapEl.appendChild(window.createEmojiMartNode(emoji, 22));

        itemEl.appendChild(avatarEl);
        itemEl.appendChild(infoEl);
        itemEl.appendChild(emojiWrapEl);

        itemEl.addEventListener('click', function() {
          const accId = Number(itemEl.getAttribute('data-account-id'));
          if (accId && accId !== wsConfig.accountId) {
            closeReactionsModal();
            if (typeof selectUser === 'function') {
              selectUser(accId);
            }
          }
        });

        bodyEl.appendChild(itemEl);
      });
    }

    // Reactions are read-only in admin spy mode, and never apply to the
    // transient optimistic "sending..."/"uploading..." placeholder bubbles.
    function canReactToContainer(container) {
      if (!container) return false;
      if (isAdminAllChatsView || activeAdminConv) return false;
      if (isWarningContainer(container)) return false;
      if (container.hasAttribute('data-sending-uid') || container.hasAttribute('data-upload-uid')) return false;
      return !!container.getAttribute('data-msg-id');
    }

    function getReactionAnchorEl(container) {
      return container.querySelector('.message-bubble, .message-media');
    }

    function closeReactionPicker() {
      reactionPicker.classList.remove('visible');
      reactionPickerContainer = null;
      if (longPressAnchorEl) {
        longPressAnchorEl.classList.remove('longpress-active');
        longPressAnchorEl = null;
      }
      resetRpCopyBtn();
    }

    // Cached picker size — measured once on first open, reused forever.
    // Caching eliminates the forced-reflow on every long-press that
    // was causing the compositing-layer flicker on mobile.
    let pickerDims = null;
    window.addEventListener('resize', function() {
      pickerDims = null;
    }, { passive: true });

    function openReactionPicker(container, x, y) {
      reactionPickerContainer = container;
      const anchorEl = getReactionAnchorEl(container) || container;
      const rect = anchorEl.getBoundingClientRect();

      let pw, ph;
      if (pickerDims) {
        // Use cached size — no reflow needed
        pw = pickerDims.w;
        ph = pickerDims.h;
      } else {
        // First open: measure once, suppressing the CSS transition so no
        // visual flash occurs. The picker is moved off-screen, made layout-
        // visible, measured, then hidden again — all in a single frame.
        reactionPicker.style.transition = 'none';
        reactionPicker.style.visibility = 'hidden';
        reactionPicker.style.left = '-9999px';
        reactionPicker.style.top = '-9999px';
        reactionPicker.classList.add('visible');
        pw = reactionPicker.offsetWidth || 240;
        ph = reactionPicker.offsetHeight || 52;
        pickerDims = { w: pw, h: ph }; // cache for all future opens
        reactionPicker.classList.remove('visible');
        reactionPicker.style.visibility = '';
      }

      // Position floating bubble centered horizontally over the message bubble
      let left = rect.left + (rect.width / 2) - (pw / 2);
      let top = rect.top - ph - 12;
      let isBelow = false;

      left = Math.max(12, Math.min(left, window.innerWidth - pw - 12));
      if (top < 12) {
        top = rect.bottom + 10;
        isBelow = true;
      }

      // Temporarily disable CSS transitions so updating left/top coordinates
      // never causes the picker to visibly slide across the screen from a
      // previous message's position.
      reactionPicker.style.transition = 'none';
      reactionPicker.style.left = left + 'px';
      reactionPicker.style.top = top + 'px';
      reactionPicker.style.transformOrigin = isBelow ? 'center top' : 'center bottom';
      
      // Force reflow so new coordinates and transform-origin are committed
      void reactionPicker.offsetWidth;
      reactionPicker.style.transition = '';

      reactionPicker.classList.add('visible');
    }

    // ── Render / re-render the badge row under one message ─────────────────
    function renderReactionsForMessage(msgUuid, reactionMap) {
      if (!msgUuid || !chatBox) return;
      const container = chatBox.querySelector('.message-container[data-msg-id="' + msgUuid + '"]');
      if (!container) return;

      let wrap = container.querySelector('.msg-reactions');
      if (!reactionMap) {
        if (wrap) wrap.remove();
        return;
      }

      let totalCount = 0;
      const distinctEmojis = [];
      let mine = false;

      const myAccountId = (typeof wsConfig !== 'undefined' && wsConfig && wsConfig.accountId)
        ? Number(wsConfig.accountId)
        : (typeof currentUserId !== 'undefined' ? Number(currentUserId) : 0);

      Object.keys(reactionMap).forEach(function(rawEmoji) {
        const ids = reactionMap[rawEmoji] || [];
        if (ids.length > 0) {
          const emoji = (rawEmoji === '❤') ? '❤️' : rawEmoji;
          if (distinctEmojis.indexOf(emoji) === -1) {
            distinctEmojis.push(emoji);
          }
          totalCount += ids.length;
          if (ids.some(function(id) { return Number(id) === myAccountId; })) {
            mine = true;
          }
        }
      });

      const bubbleWrapper = container.querySelector('.bubble-wrapper');

      if (totalCount === 0) {
        if (wrap) wrap.remove();
        if (bubbleWrapper) bubbleWrapper.classList.remove('has-reactions');
        container.classList.remove('has-reactions');
        return;
      }

      if (bubbleWrapper) {
        bubbleWrapper.classList.add('has-reactions');
      }
      container.classList.add('has-reactions');

      if (!wrap) {
        wrap = document.createElement('div');
        wrap.className = 'msg-reactions';
        (bubbleWrapper || container).appendChild(wrap);
      }

      wrap.textContent = '';
      const pillBtn = document.createElement('button');
      pillBtn.type = 'button';
      pillBtn.className = 'msg-reactions-pill' + (mine ? ' mine' : '');
      pillBtn.setAttribute('data-msg-reactions', '1');

      const emojisSpan = document.createElement('span');
      emojisSpan.className = 'reaction-emojis';
      distinctEmojis.forEach(function(em) {
        emojisSpan.appendChild(window.createEmojiMartNode(em, 15));
      });
      pillBtn.appendChild(emojisSpan);

      if (totalCount >= 2) {
        const countLabel = totalCount > 99 ? '99+' : String(totalCount);
        const countSpan = document.createElement('span');
        countSpan.className = 'reaction-total-count';
        countSpan.textContent = countLabel;
        pillBtn.appendChild(countSpan);
      }

      wrap.appendChild(pillBtn);
    }

    // Expose renderReactionsForMessage globally so ws.onmessage in app-part1.js
    // can immediately re-render reactions upon receiving WebSocket push events
    window.renderReactionsForMessage = renderReactionsForMessage;

    // ── Persist a toggle to the server & broadcast over WebSocket ───────────
    function sendReaction(container, emoji) {
      if (!container) return;
      const msgUuid = container.getAttribute('data-msg-id');
      if (!msgUuid) return;

      const normEmoji = (emoji === '❤') ? '❤️' : String(emoji || '');
      if (!normEmoji) return;

      const params = new URLSearchParams();
      params.set('msg_uuid', msgUuid);
      params.set('emoji', normEmoji);
      if (isGlobalChat) {
        const targetConvId = (typeof getActiveChannelConvId === 'function')
          ? getActiveChannelConvId()
          : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
        const isOffice = Boolean(targetConvId && targetConvId.startsWith('office_'));
        const isCustom = Boolean(targetConvId && targetConvId.startsWith('gc_'));
        const effectiveChatType = isCustom ? 'custom_gc' : (isOffice ? 'office_gc' : 'global');
        params.set('chat_type', effectiveChatType);
        params.set('conv_id', targetConvId || 'global');
      } else if (activeDM) {
        params.set('chat_type', 'private');
        params.set('target_id', activeDMAccountId || 0);
        params.set('target_user', activeDM);
      } else {
        return; // no active chat to react in (e.g. admin spy view)
      }

      fetch('react.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: params.toString()
      })
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (data && data.success) {
            if (typeof dmMessageCache !== 'undefined') {
              dmMessageCache.clear();
            }
            renderReactionsForMessage(data.msg_uuid, data.reactions || {});
            if (typeof syncActiveChatCacheFromDom === 'function') syncActiveChatCacheFromDom();

            // Broadcast reaction in real-time over WebSocket, exactly like chat messages
            if (typeof ws !== 'undefined' && ws && ws.readyState === WebSocket.OPEN) {
              const recipId = activeDMAccountId || Number(data.target_id) || null;
              const targetConvId = (typeof getActiveChannelConvId === 'function')
                ? getActiveChannelConvId()
                : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
              const isOffice = Boolean(targetConvId && targetConvId.startsWith('office_'));
              const isCustom = Boolean(targetConvId && targetConvId.startsWith('gc_'));
              const effectiveChatType = isGlobalChat ? (isCustom ? 'custom_gc' : (isOffice ? 'office_gc' : 'global')) : 'private';
              ws.send(JSON.stringify({
                type: 'reaction',
                chat_type: effectiveChatType,
                conv_id: isGlobalChat ? (targetConvId || 'global') : null,
                recipient_id: recipId,
                msg_uuid: data.msg_uuid,
                emoji: data.emoji,
                reactions: data.reactions || {}
              }));
            }
          } else if (data && data.error) {
            console.error('Reaction toggle failed:', data.error);
          }
        })
        .catch(function(err) {
          console.error('Network error during reaction toggle:', err);
        });
    }

    // ── Trigger 1: right-click (desktop) ─────────────────────────────────
    chatBox.addEventListener('contextmenu', function(e) {
      const container = e.target.closest('.message-container[data-msg-id]');
      if (!container || !canReactToContainer(container)) return;
      e.preventDefault();
      openReactionPicker(container, e.clientX, e.clientY);
    });

    // ── Trigger 2: long-press (mobile/touch) ─────────────────────────────
    // Two problems we guard against:
    //
    // A) "Pre-click emoji" — after the 450 ms timer fires and the picker
    //    opens, lifting the finger generates a synthetic 'click' at the
    //    finger's coordinates.  If the picker happens to sit at those coords
    //    (or close to them) the emoji button under the finger receives a
    //    click and a reaction is sent without the user intending it.
    //
    // B) "Timestamp on long press" — the same synthetic click bubbles
    //    through chatBox and triggers the timestamp-toggle handler.
    //
    // Fix A: time-based guard in the picker's own click listener.
    //   We record the moment the picker opens; clicks that arrive within
    //   PICKER_GUARD_MS are treated as the synthetic post-long-press click
    //   and ignored.
    //
    // Fix B: longPressJustFired flag.
    //   Set when the timer fires.  NOT reset in touchend (the synthetic
    //   click hasn't fired yet at that point); instead consumed inside
    //   document.click so both the timestamp handler and the dismiss
    //   handler see it while it is still true.

    let longPressJustFired = false;
    let longPressPickerOpenTime = 0;
    const PICKER_GUARD_MS = 400; // ignore picker clicks within this window of opening

    chatBox.addEventListener('touchstart', function(e) {
      if (e.touches.length !== 1) return;
      const container = e.target.closest('.message-container[data-msg-id]');
      if (!container || !canReactToContainer(container)) return;

      longPressStartX = e.touches[0].clientX;
      longPressStartY = e.touches[0].clientY;
      const touchX = longPressStartX;
      const touchY = longPressStartY;

      clearTimeout(longPressTimer);
      longPressTimer = setTimeout(function() {
        longPressTimer = null;
        longPressJustFired = true;       // suppress upcoming synthetic click
        longPressPickerOpenTime = Date.now(); // time-guard for picker tap
        lastMsgTapTime = 0;
        lastMsgTapContainer = null;
        longPressAnchorEl = getReactionAnchorEl(container);
        if (longPressAnchorEl) longPressAnchorEl.classList.add('longpress-active');
        if (navigator.vibrate) { try { navigator.vibrate(15); } catch (err) {} }
        openReactionPicker(container, touchX, touchY);
      }, LONG_PRESS_MS);
    }, { passive: true });

    chatBox.addEventListener('touchmove', function(e) {
      if (e.touches.length !== 1) return;
      const dx = Math.abs(e.touches[0].clientX - longPressStartX);
      const dy = Math.abs(e.touches[0].clientY - longPressStartY);
      const moved = dx > LONG_PRESS_MOVE_TOLERANCE || dy > LONG_PRESS_MOVE_TOLERANCE;
      if (moved) {
        // Cancel pending long-press if still waiting
        if (longPressTimer) {
          clearTimeout(longPressTimer);
          longPressTimer = null;
        }
        // If picker already opened and finger moved significantly, close it
        if (reactionPicker.classList.contains('visible') && (dx > 20 || dy > 20)) {
          closeReactionPicker();
          longPressJustFired = false;
        }
      }
    }, { passive: true });

    chatBox.addEventListener('touchend', function() {
      // Only cancel the pending timer here.
      // Do NOT reset longPressJustFired — it must still be true when the
      // browser fires the synthetic 'click' event that follows touchend.
      // The flag is consumed (reset to false) inside document.click below.
      if (longPressTimer) {
        clearTimeout(longPressTimer);
        longPressTimer = null;
      }
    }, { passive: true });
    chatBox.addEventListener('touchcancel', function() {
      clearTimeout(longPressTimer);
      longPressTimer = null;
      longPressJustFired = false;
    }, { passive: true });

    function getMessageTextToCopy(container) {
      if (!container) return '';
      const contentEl = container.querySelector('.message-bubble .message-content');
      if (contentEl) {
        if (contentEl.dataset && contentEl.dataset.fullText) {
          return contentEl.dataset.fullText;
        }
        const clone = contentEl.cloneNode(true);
        const rm = clone.querySelector('.read-more-link');
        if (rm) rm.remove();
        return (clone.textContent || clone.innerText || '').trim();
      }
      const link = container.querySelector('a.chat-attachment-link, a.file-link, .message-media a');
      if (link && link.href) return link.href;
      const img = container.querySelector('.message-media img, img.chat-viewable-image');
      if (img && img.src) return img.src;
      return '';
    }

    function copyChatText(text) {
      if (!text) return;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).catch(function() {
          fallbackChatCopy(text);
        });
      } else {
        fallbackChatCopy(text);
      }
    }

    function fallbackChatCopy(text) {
      try {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.top = '-9999px';
        ta.style.left = '-9999px';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        document.execCommand('copy');
        ta.remove();
      } catch (err) {
        console.error('Fallback copy failed', err);
      }
    }

    // ── Picker emoji tap & Copy button tap ─────────────────────────────────
    // Secondary guard: ignore clicks that arrive within PICKER_GUARD_MS of
    // the picker opening — those are the synthetic post-long-press clicks.
    reactionPicker.addEventListener('click', function(e) {
      if (Date.now() - longPressPickerOpenTime < PICKER_GUARD_MS) return;

      const copyBtn = e.target.closest('.rp-copy');
      if (copyBtn && reactionPickerContainer) {
        const textToCopy = getMessageTextToCopy(reactionPickerContainer);
        if (textToCopy) {
          copyChatText(textToCopy);
        }
        closeReactionPicker();
        return;
      }

      const btn = e.target.closest('.reaction-picker-btn');
      if (!btn || !reactionPickerContainer) return;
      sendReaction(reactionPickerContainer, btn.getAttribute('data-emoji'));
      closeReactionPicker();
    });

    // ── Tap reaction pill: open reaction details modal ────────────────────
    chatBox.addEventListener('click', function(e) {
      if (longPressJustFired) return; // synthetic click after long-press, skip
      const pill = e.target.closest('.msg-reactions-pill, .msg-reactions');
      if (!pill) return;
      const container = pill.closest('.message-container[data-msg-id]');
      if (!container) return;
      const msgUuid = container.getAttribute('data-msg-id');
      if (msgUuid) {
        openReactionsModal(msgUuid);
      }
    });

    // ── Dismiss the picker / modal ─────────────────────────────────────────
    // On mobile, 'click' can be delayed or swallowed; also listen on
    // touchstart outside the picker for immediate, reliable dismissal.
    document.addEventListener('touchstart', function(e) {
      if (!reactionPicker.classList.contains('visible')) return;
      if (longPressJustFired) return; // picker JUST opened — don't dismiss yet
      if (e.target.closest('#reactionPicker')) return;
      closeReactionPicker();
    }, { passive: true });
    document.addEventListener('click', function(e) {
      // Consume the synthetic post-long-press click here (primary guard for
      // both fix A and fix B).  Reset the flag so subsequent real clicks
      // are handled normally.
      if (longPressJustFired) {
        longPressJustFired = false;
        return;
      }
      if (!reactionPicker.classList.contains('visible')) return;
      if (e.target.closest('#reactionPicker')) return;
      closeReactionPicker();
    });
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        closeReactionPicker();
        closeReactionsModal();
      }
    });
    chatBox.addEventListener('scroll', closeReactionPicker, { passive: true });

    // Monitor scroll position
    chatBox.addEventListener('scroll', function() {
      const atBottom = isAtBottom();
      const viewingOlder = (isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder)) || window.replyJumpActive;
      const userActivelyInteracting = !!(isTouchDown || window.isTouchDown || isUserScrollingOrTouching || window.isUserScrollingOrTouching);
      
      if (atBottom && !viewingOlder) {
        shouldAutoScroll = true;
        userScrolledUp = false;
        hideScrollIndicator();
        if (activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
          markRead(activeDM);
        }
      } else if (!viewingOlder && !userActivelyInteracting && (performance.now() < programmaticBottomLockUntil || !chatFullyLoaded || activeScrollAnimationId !== null)) {
        // Programmatic initial load / settle / animation — never let layout shifts flip userScrolledUp
        if (performance.now() < programmaticBottomLockUntil && activeScrollAnimationId === null) {
          chatBox.scrollTop = chatBox.scrollHeight;
        }
        hideScrollIndicator();
      } else {
        shouldAutoScroll = false;
        userScrolledUp = true;
        if (viewingOlder) {
          // While viewing older history, always show the "Go to bottom" button
          // so the user can easily jump back to latest messages anytime.
          showScrollIndicator(0);
        } else if (chatFullyLoaded && !isMobileVirtualKeyboardActive()) {
          // Show scroll button when initial load is done AND user has scrolled up away from bottom
          const distance = chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight;
          if (distance > 150) {
            const hasMessages = chatBox.querySelectorAll('.message-container').length > 0;
            if (hasMessages) {
              showScrollIndicator(0);
            }
          } else if (distance <= 100) {
            hideScrollIndicator();
          }
        } else if (chatFullyLoaded) {
          const distance = chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight;
          if (distance <= 100 && !viewingOlder) {
            hideScrollIndicator();
          }
        }
      }
    });

    // Ensure scroll position is maintained at latest chat when images finish loading
    chatBox.addEventListener('load', function(event) {
      if (isTouchDown || isUserScrollingOrTouching || window.isTouchDown || window.isUserScrollingOrTouching) return;
      if (event.target.tagName === 'IMG') {
        const viewingOlder = (isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder)) || window.replyJumpActive;
        if (viewingOlder || userScrolledUp) return; // Never auto-scroll to bottom when user is viewing older messages or scrolled up
        if (shouldAutoScroll) {
          scrollToBottom(false, true, false);
        }
      }
    }, true);

    // Hide broken/missing images completely — no broken-image icon shown.
    // Uses capture so it fires even if the img has no bubbling listener.
    chatBox.addEventListener('error', function(event) {
      const el = event.target;
      if (!el || !el.tagName) return;

      if (el.tagName === 'IMG') {
        if (scrollAnchorObserver) scrollAnchorObserver.unobserve(el);
        if (el.classList.contains('reply-quote-image')) {
          // Remove the reply quote image container entirely
          const container = el.closest('.reply-quote-image-container, .reply-quote');
          if (container) container.remove();
          else el.remove();
        } else if (el.classList.contains('chat-viewable-image')) {
          // Capture the message-container BEFORE detaching anything — once
          // an element is removed its parentNode goes null, so .closest()
          // can no longer walk up past it to find an ancestor.
          const msgContainer = el.closest('.message-container');
          // Remove the closest wrapping media element
          const mediaWrap = el.closest('.message-media') || el.parentElement;
          if (mediaWrap && mediaWrap !== el) {
            mediaWrap.remove();
          } else {
            el.remove();
          }
          hideMessageContainerIfEmpty(msgContainer);
        }
      } else if (el.tagName === 'AUDIO' || el.tagName === 'SOURCE') {
        // A deleted/missing audio file fires a native 'error' event on the
        // <audio> (or its <source>) the same way a missing <img> does — so
        // this removes it instantly too, no page refresh needed. Whole
        // message-bubble goes (filename label + player live in the same
        // bubble), not just the <audio> tag.
        const audioEl = el.tagName === 'AUDIO' ? el : el.closest('audio');
        const bubble = audioEl ? (audioEl.closest('.message-bubble') || audioEl.parentElement) : null;
        if (bubble) {
          const msgContainer = bubble.closest('.message-container');
          bubble.remove();
          hideMessageContainerIfEmpty(msgContainer);
        }
      }
    }, true);

    // Non-image, non-audio attachments (PDFs and any other file type) are
    // rendered as a plain <a href="uploads/..."> filename link — unlike
    // <img>/<audio>, a link never auto-fetches its target, so there's no
    // native browser 'error' event to hook into the way the two handlers
    // above do. To still make a deleted file's name disappear from the chat
    // UI on its own (no manual page refresh required), every such link is
    // verified with a lightweight HEAD request as soon as it's added to the
    // DOM, and removed if the file no longer exists on the server.
    //
    // Dedup: `attachmentUrlCache` is keyed by URL (not by DOM element), so
    // the SAME file only ever gets ONE HEAD request for the lifetime of the
    // open chat — no matter how many messages reference it or how many
    // times "load older" re-renders that stretch of history. A result of
    // `false` (missing) is remembered and reused instantly for any element
    // that references that URL afterwards, with zero extra network calls.
    // `attachmentPending` holds elements waiting on a still-in-flight check
    // for a URL that's already being verified elsewhere, so a burst of
    // identical links (e.g. the same PDF quoted in several replies) never
    // fires more than one HEAD request between them either.
    const attachmentUrlCache = new Map(); // href -> true (exists) | false (missing)
    const attachmentPending  = new Map(); // href -> [elements waiting on the in-flight check]

    function verifyAttachmentLink(a) {
      if (!a || a.dataset.attachmentChecked === '1') return;
      a.dataset.attachmentChecked = '1';
      const href = a.getAttribute('href') || '';
      if (!/^uploads\//.test(href)) return;

      if (attachmentUrlCache.has(href)) {
        if (attachmentUrlCache.get(href) === false) removeAttachmentLink(a);
        return; // known-good, or already resolved — no new request either way
      }

      if (attachmentPending.has(href)) {
        attachmentPending.get(href).push(a); // ride along with the in-flight check
        return;
      }

      attachmentPending.set(href, [a]);

      fetch(href, { method: 'HEAD', credentials: 'same-origin', cache: 'no-store' })
        .then(function (res) { resolveAttachmentCheck(href, res.ok); })
        .catch(function () { resolveAttachmentCheck(href, false); });
    }

    function resolveAttachmentCheck(href, exists) {
      attachmentUrlCache.set(href, exists);
      const waiting = attachmentPending.get(href) || [];
      attachmentPending.delete(href);
      if (!exists) waiting.forEach(removeAttachmentLink);
    }

    function removeAttachmentLink(a) {
      if (!a || !a.isConnected) return;
      const bubble = a.closest('.message-bubble');
      const msgContainer = bubble ? bubble.closest('.message-container') : null;
      a.remove();
      if (bubble) {
        const content = bubble.querySelector('.message-content');
        // Content div now empty (no text, no remaining links/images) — drop the bubble.
        if (content && content.textContent.trim() === '' && !content.querySelector('a, img')) {
          bubble.remove();
        }
      }
      hideMessageContainerIfEmpty(msgContainer);
    }

    // Shared helper: once a piece of message content is gone, check whether
    // its message-container has anything left at all; if not, hide the
    // whole thing so no empty bubble/avatar row lingers in the chat. Caller
    // must pass the .message-container reference captured BEFORE removing
    // anything (see note above on .closest() + .remove() ordering).
    function hideMessageContainerIfEmpty(msgContainer) {
      if (!msgContainer) return;
      const bubbleWrapper = msgContainer.querySelector('.bubble-wrapper');
      const remaining = bubbleWrapper
        ? bubbleWrapper.querySelectorAll('.message-bubble, .message-media')
        : [];
      if (remaining.length === 0) msgContainer.style.display = 'none';
    }

    // Scans a freshly-added chunk of chat HTML for attachment links and
    // kicks off their existence check. Called from a MutationObserver below
    // so this covers every code path that injects messages into chatBox
    // (initial load, "load older", WebSocket-pushed new messages, etc.)
    // without needing to hook each call site individually.
    function scanForAttachmentLinks(root) {
      if (!root || !root.querySelectorAll) return;
      const links = root.matches && root.matches('.message-content a[href^="uploads/"]')
        ? [root]
        : Array.prototype.slice.call(root.querySelectorAll('.message-content a[href^="uploads/"]'));
      links.forEach(verifyAttachmentLink);
    }

    // Run once for whatever's already rendered on first load...
    scanForAttachmentLinks(chatBox);

    // ...and keep watching for anything appended/inserted afterwards.
    const attachmentLinkObserver = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === 1) scanForAttachmentLinks(node);
        });
      });
    });
    attachmentLinkObserver.observe(chatBox, { childList: true, subtree: true });

    // "Go to bottom" is about to force-reload the latest window — stamp
    // sessionStorage as "at bottom" for this chat BEFORE the reload happens.
    // Without this, the scroll listener's last write (saved while the user
    // was up in the older/backread batch) leaves chatScrollAtBottom_<key>
    // as 'false', so handleFirstLoadScroll() (called once the fresh latest
    // window lands) would try to restore that stale, scrolled-up position
    // instead of actually landing on the newest message.
    function forceBottomScrollState(activeKey) {
      if (!activeKey) return;
      sessionStorage.setItem('chatScrollAtBottom_' + activeKey, 'true');
      sessionStorage.removeItem('chatScroll_' + activeKey);
      sessionStorage.removeItem('chatScrollHeight_' + activeKey);
    }

    // Return to the latest live conversation at the bottom.
    // If user was viewing older history (e.g. jumped or backread), cleans up
    // stale cursor state, clears older messages, and reloads the latest batch.
    function returnToLatestChat() {
      resetChatScrollTouchFlags(true);
      programmaticBottomLockUntil = performance.now() + 700;
      window.replyJumpActive = false;
      shouldAutoScroll = true;
      userScrolledUp = false;
      if (typeof hideBackreadTopLoader === 'function') hideBackreadTopLoader();
      hideScrollIndicator(true);

      if (isGlobalChat && gcViewingOlder) {
        gcViewingOlder = false;
        gcCursor = '';
        removePaginationBtn();
        const curCid = (typeof getActiveChannelConvId === 'function') ? getActiveChannelConvId() : 'global';
        forceBottomScrollState(curCid || '__global__');
        if (typeof globalChatCache !== 'undefined' && (!curCid || curCid === 'global')) globalChatCache = null;
        if (typeof channelMessageCache !== 'undefined' && channelMessageCache.delete && curCid) {
          channelMessageCache.delete(curCid);
        }
        chatBox.innerHTML = '';
        isFirstLoad = true;
        chatFullyLoaded = false;
        loadGlobalChat(false, false, true);
        return true;
      }
      if (!isGlobalChat && activeAdminConv && adminConvViewingOlder) {
        adminConvViewingOlder = false;
        adminConvCursor = '';
        removePaginationBtn();
        forceBottomScrollState('__admin__' + activeAdminConv);
        chatBox.innerHTML = '';
        isFirstLoad = true;
        chatFullyLoaded = false;
        loadAdminConv(activeAdminConv, false, false);
        return true;
      }
      if (!isGlobalChat && !activeAdminConv && activeDM && dmViewingOlder) {
        dmViewingOlder = false;
        dmCursor = '';
        removePaginationBtn();
        forceBottomScrollState(activeDM);
        if (typeof dmMessageCache !== 'undefined' && dmMessageCache && dmMessageCache.delete) {
          if (activeDM) dmMessageCache.delete(activeDM);
          if (activeDMAccountId) {
            dmMessageCache.delete('id_' + activeDMAccountId);
            dmMessageCache.delete(String(activeDMAccountId));
          }
        }
        chatBox.innerHTML = '';
        isFirstLoad = true;
        chatFullyLoaded = false;
        loadChat(false, false, true);
        return true;
      }

      handleFirstLoadScroll();
      return false;
    }
    window.returnToLatestChat = returnToLatestChat;

    // Click scroll indicator to go to bottom
    scrollIndicator.addEventListener('click', function() {
      returnToLatestChat();
    });
    scrollIndicator.addEventListener('keydown', function(e) {
      if (e.key === ' ' || e.key === 'Enter') {
        e.preventDefault();
        returnToLatestChat();
      }
    });

    // ── Auto-load older messages on backread (replaces the old floating
    // "Load Older Messages" button) ─────────────────────────────────────
    // Once the user scrolls up near the top of the currently loaded window,
    // the next BACKREAD_BATCH (or whatever's left) is fetched and prepended
    // automatically — no button, no tap required.
    //
    // Perf notes:
    //   - `scroll` can fire dozens of times per animation frame (trackpads,
    //     high-refresh displays), so the actual check is batched to at most
    //     once per frame via requestAnimationFrame + a ticking flag, instead
    //     of running on every single event.
    //   - The listener is `passive: true` since it never calls
    //     preventDefault(), so it can't block the browser's scroll thread.
    //   - The real work short-circuits immediately (cheap flag reads) if
    //     the chat isn't fully loaded yet, the user isn't near the top, a
    //     fetch for this chat is already in flight, or there's nothing left
    //     to load — so the common case (scrolling anywhere but the very top)
    //     costs almost nothing.
    const AUTO_LOAD_OLDER_THRESHOLD_PX = 150;
    let autoLoadOlderTicking = false;

    function currentChatHasOlderMessages() {
      if (activeAdminConv) return adminConvHasMore;
      if (isGlobalChat) return gcHasMore;
      if (activeDM) return dmHasMore;
      return false;
    }

    function currentChatIsLoadingOlder() {
      if (activeAdminConv) return isLoadingAdminConv;
      if (isGlobalChat) return isLoadingGC;
      if (activeDM) return isLoadingChat;
      return true;
    }

    function maybeAutoLoadOlderMessages() {
      if (!chatFullyLoaded) return;
      if (isAdminAllChatsView && !activeAdminConv) return; // spy mode's conversation LIST is showing, no transcript open
      if (chatBox.scrollHeight <= chatBox.clientHeight) return; // chat doesn't overflow, user is not scrolling older
      if (chatBox.scrollTop > AUTO_LOAD_OLDER_THRESHOLD_PX) return;
      if (currentChatIsLoadingOlder()) return; // a fetch is already in flight
      if (!currentChatHasOlderMessages()) return; // nothing left to fetch
      loadOlderMessages();
    }

    chatBox.addEventListener('scroll', function() {
      if (autoLoadOlderTicking) return;
      autoLoadOlderTicking = true;
      requestAnimationFrame(function() {
        maybeAutoLoadOlderMessages();
        autoLoadOlderTicking = false;
      });
    }, { passive: true });

    // Generate initials from name
    function getInitials(name) {
      return name
        .split(' ')
        .map(word => word[0])
        .join('')
        .toUpperCase()
        .slice(0, 2);
    }

    // ── Emoji-only detection ──
    // Returns true when the entire trimmed string is composed only of emoji characters
    // AND does not exceed the "Read More..." limit (up to 25 emojis stay jumbo without a
    // bubble; >25 render inside a regular chat bubble with "Read More...").
    function isEmojiOnly(str) {
      if (!str) return false;
      if (typeof isEmojiOnlyText === 'function') {
        if (!isEmojiOnlyText(str)) return false;
        if (typeof countEmojiUnits === 'function') {
          return countEmojiUnits(str, 25) <= 25;
        }
      }
      if (typeof readMoreNeeded === 'function' && readMoreNeeded(str)) return false;
      const stripped = str.replace(/\s/g, '');
      if (!stripped || /[a-zA-Z]/.test(stripped)) return false;
      const stripRe = /(?:[\p{Emoji_Presentation}\p{Extended_Pictographic}\u{1F3FB}-\u{1F3FF}\u200D\uFE0F]|\uD83C[\uDDE0-\uDDFF]\uD83C[\uDDE0-\uDDFF]|[\u0023\u002A\u0030-\u0039]\uFE0F?\u20E3|\p{Emoji}\uFE0F)/gu;
      return stripped.replace(stripRe, '') === '';
    }

    function countEmojisInMessage(str) {
      if (!str) return 0;
      const graphemes = (typeof splitGraphemes === 'function')
        ? splitGraphemes(str)
        : Array.from(str);
      const emojiUnitRe = /^(?:[\p{Emoji_Presentation}\p{Extended_Pictographic}\u{1F3FB}-\u{1F3FF}\u200D\uFE0F]|\uD83C[\uDDE0-\uDDFF]\uD83C[\uDDE0-\uDDFF]|[\u0023\u002A\u0030-\u0039]\uFE0F?\u20E3|\p{Emoji}\uFE0F)+$/u;
      let count = 0;
      for (let i = 0; i < graphemes.length; i++) {
        const g = graphemes[i];
        if (!g || /^\s+$/.test(g)) continue;
        if (emojiUnitRe.test(g)) {
          count++;
        }
      }
      return count;
    }

    function getMaxEmojisPerMessage() {
      return 5;
    }

    // ── Auto-linkify URLs inside message text ──
    // Turns any plain-text http(s):// or www. URL found in a message bubble
    // into a real, clickable <a> that opens in a new tab. Only touches raw
    // text nodes (never other markup already inside the bubble, e.g. images)
    // and marks each content element once it's been processed so re-running
    // this on every poll/reconcile never double-wraps an already-linkified
    // message.
    // URL_REGEX and linkifyContent are defined in app-part1.js
    if (typeof linkifyContent === 'undefined' && typeof window.linkifyContent === 'function') {
      var linkifyContent = window.linkifyContent;
    }

    // Walk all rendered bubbles (within optional root, defaulting to chatBox)
    // and apply / remove the emoji-only class + "Read More..." truncation.
    // Also force image/audio (.message-media) timestamps to stay permanently
    // visible — unlike text bubbles, their date/time should never be hidden
    // by the click-to-toggle behavior below.
    function applyEmojiOnly(rootEl) {
      const scope = rootEl || chatBox;
      if (!scope || !scope.querySelectorAll) return;
      scope.querySelectorAll('.message-bubble').forEach(function(bubble) {
        const contentEl = bubble.querySelector('.message-content');
        if (!contentEl) return;
        if (bubble.closest('.message-container.user-moved') || contentEl.classList.contains('no-image-note')) {
          bubble.classList.remove('emoji-only');
          contentEl.dataset.emojiChecked = '1';
          contentEl.dataset.readmoreChecked = '1';
          return;
        }
        if (contentEl.dataset.emojiChecked === '1' && contentEl.dataset.readmoreChecked === '1') {
          if (typeof window.renderEmojiMartInElement === 'function' && contentEl.dataset.emRendered !== '1') {
            window.renderEmojiMartInElement(contentEl);
          }
          return;
        }
        linkifyContent(contentEl);
        applyReadMoreToElement(contentEl);
        const text = contentEl.dataset.fullText || contentEl.textContent || '';
        const hasReadMore = !!contentEl.dataset.fullText || !!contentEl.querySelector('.read-more-link');
        if (!hasReadMore && isEmojiOnly(text)) {
          bubble.classList.add('emoji-only');
        } else {
          bubble.classList.remove('emoji-only');
        }
        if (typeof window.renderEmojiMartInElement === 'function') {
          window.renderEmojiMartInElement(contentEl);
        }
        contentEl.dataset.emojiChecked = '1';
      });

      scope.querySelectorAll('.reply-quote-text').forEach(function(rqText) {
        if (typeof window.renderEmojiMartInElement === 'function') {
          window.renderEmojiMartInElement(rqText);
        }
      });

      scope.querySelectorAll('.message-media').forEach(function(media) {
        const wrapper = media.closest('.bubble-wrapper');
        const timestamp = wrapper && wrapper.querySelector('.message-click-timestamp');
        if (timestamp) timestamp.classList.add('show-timestamp');
      });
    }

    // Get current time formatted
    function getCurrentTime() {
      const now = new Date();
      return now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    // Helper: extract a stable key from a message element
    function getMessageKey(el) {
      if (el && typeof el.getAttribute === 'function') {
        const msgId = el.getAttribute('data-msg-id');
        if (msgId) {
          const isMoved = el.classList && el.classList.contains('user-moved') ? 'moved' : 'active';
          const editCount = el.getAttribute('data-edit-count') || '0';
          const mc = el.querySelector('.message-content');
          const rawContent = (mc ? (mc.dataset.fullText || mc.textContent) : (el.querySelector('.message-file a span') || el.querySelector('.message-file'))?.textContent)?.trim() || '';
          const contentSig = rawContent.length > 64 ? (rawContent.length + ':' + rawContent.slice(0, 48)) : rawContent;
          const replyTo = el.getAttribute('data-reply-to') || '';
          const rqEl = el.querySelector('.reply-quote');
          const rqText = rqEl ? (rqEl.getAttribute('data-reply-file') || rqEl.getAttribute('data-filename') || rqEl.textContent?.trim()?.slice(0, 32) || '') : '';
          const mediaFile = el.querySelector('.chat-viewable-image, .chat-image-lazy-load, .chat-image-broken')?.getAttribute('data-file-name')
            || el.querySelector('.chat-viewable-image, .chat-image-lazy-load, .chat-image-broken')?.getAttribute('data-filename') || '';
          const bubbleType = el.querySelector('.message-bubble') ? 'bubble' : (el.querySelector('.message-media') ? 'media' : 'file');
          return msgId + '|' + isMoved + '|' + editCount + '|' + replyTo + '|' + rqText + '|' + mediaFile + '|' + bubbleType + '|' + contentSig;
        }
      }
      if (el && el.classList && el.classList.contains('empty-chat')) {
        return 'empty-chat|' + (el.textContent || '').trim().replace(/\s+/g, ' ');
      }
      const sender  = (el.querySelector('.message-sender')?.textContent?.trim() || '').toLowerCase();
      const time    = (el.querySelector('.message-time') || el.querySelector('.message-click-timestamp'))?.textContent?.trim() || '';
      const mc      = el.querySelector('.message-content');
      const rawContent = (mc ? (mc.dataset.fullText || mc.textContent) : (el.querySelector('.message-file a span') || el.querySelector('.message-file'))?.textContent)?.trim() || '';
      const contentSig = rawContent.length > 64 ? (rawContent.length + ':' + rawContent.slice(0, 48)) : rawContent;
      return sender + '|' + time + '|' + contentSig;
    }

    // Track if this is the first load (page refresh/initial visit)
    let isFirstLoad = true;

    // Guard against overlapping load.php requests — never block for isSending/isUploading
    let isLoadingChat = false;

    // ── loadGlobalChat: fetches from load.php with pagination ────────────────
    let isLoadingGC = false;

    function processGlobalChatData(data, loadOlderMode = false, isCachePaint = false, isAutoPoll = false) {
      if (!data) return;
      if (!loadOlderMode && !isCachePaint && typeof cacheGlobalChatSnapshot === 'function') {
        cacheGlobalChatSnapshot(data);
      }
      const newHtml    = data.html || '';
      gcHasMore        = data.hasMore || false;

      if (!loadOlderMode && !newHtml.trim()) {
        const isOffice = window.activeChannel === 'office';
        const isCustom = window.activeChannel === 'gc';
        const title = (isOffice && window.currentOfficeInfo)
          ? (window.currentOfficeInfo.office_code || window.currentOfficeInfo.display_title || 'Office Group Chat')
          : (isCustom && window.activeCustomGc
            ? (window.activeCustomGc.name || window.activeCustomGc.full_name || 'Group Chat')
            : 'Global Chat');
        const sub = isOffice
          ? 'No messages yet. Say hello to your office team!'
          : (isCustom
            ? 'No messages yet. Say hello to your group!'
            : 'No messages yet. Send a message to get the conversation started!');
        chatBox.innerHTML = `<div class="empty-chat">
          <div class="chat-icon">
            <svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
          </div>
          <h3>${escapeHtml(title)}</h3>
          <p>${escapeHtml(sub)}</p>
        </div>`;
        isFirstLoad = false;
        return;
      }

      if (loadOlderMode) {
        shouldAutoScroll = false;
        userScrolledUp = true;
        gcCursor = data.nextCursor || '';
        gcViewingOlder = true;

        const anchor = (typeof captureScrollAnchor === 'function') ? captureScrollAnchor() : (window.captureScrollAnchor ? window.captureScrollAnchor() : null);
        const prevScrollHeight = chatBox.scrollHeight;
        const prevScrollTop = chatBox.scrollTop;

        const temp = document.createElement('div');
        temp.innerHTML = newHtml;
        const oldItems = Array.from(temp.querySelectorAll('.message-container'));

        const existingIds = new Set(
          Array.from(chatBox.querySelectorAll('.message-container[data-msg-id]'))
            .map(el => el.getAttribute('data-msg-id'))
        );

        const frag = document.createDocumentFragment();
        const insertedItems = []; // only items actually inserted into DOM
        oldItems.forEach(el => {
          const msgId = el.getAttribute('data-msg-id');
          if (msgId && !existingIds.has(msgId)) {
            frag.appendChild(el);
            insertedItems.push(el);
          }
        });

        if (insertedItems.length === 0) {
          gcHasMore = false;
          showNoMoreOlderNotice();
          const restoreEmptyGcFn = (typeof restoreScrollAnchor === 'function') ? restoreScrollAnchor : (window.restoreScrollAnchor ? window.restoreScrollAnchor : null);
          if (anchor && restoreEmptyGcFn) restoreEmptyGcFn(anchor, []);
          return;
        }

        const insertRef = chatBox.querySelector('.message-container, .date-divider') || chatBox.firstChild;
        if (insertRef) {
          chatBox.insertBefore(frag, insertRef);
        } else {
          chatBox.appendChild(frag);
        }

        if (!gcHasMore) showNoMoreOlderNotice();
        applyAdminBadges();
        applyEmojiOnly();

        const restoreFn = (typeof restoreScrollAnchor === 'function') ? restoreScrollAnchor : (window.restoreScrollAnchor ? window.restoreScrollAnchor : null);
        if (anchor && restoreFn) {
          restoreFn(anchor, insertedItems);
        } else {
          const safePrevScrollTop = Math.max(0, prevScrollTop);
          const heightDiff = chatBox.scrollHeight - prevScrollHeight;
          if (heightDiff > 0) {
            chatBox.scrollTop = safePrevScrollTop + heightDiff;
          }
        }

        trimWindowFromBottom(MAX_WINDOW);
        if (gcHasMore && !document.getElementById('loadOlderBtn')) insertLoadOlderBtn();
        attachImageLoadListeners();
        return;
      }

      const wasAtBottom = isAtBottom();
      if (gcCursor === '') gcCursor = data.nextCursor || ''; // establish the cursor pointer
      const temp = document.createElement('div');
      temp.innerHTML = newHtml;
      const newMessages     = Array.from(temp.querySelectorAll('.message-container, .empty-chat'));
      const currentMessages = Array.from(chatBox.querySelectorAll('.message-container:not([data-sending-uid]):not([data-upload-uid]), .empty-chat'));
      const newKeys = newMessages.map(getMessageKey);
      const curKeys = currentMessages.map(getMessageKey);

      const rec = reconcilePoll(newMessages, currentMessages, newKeys, curKeys);
      if (typeof syncReactionsFromNewHtml === 'function') syncReactionsFromNewHtml(newMessages);

      if (rec.type === 'nochange') {
        applyEmojiOnly();
        if (isFirstLoad) {
          if (!isCachePaint) isFirstLoad = false;
          handleFirstLoadScroll(isCachePaint);
        }
        if (gcHasMore && !document.getElementById('loadOlderBtn') && !document.getElementById('noMoreOlderNotice')) insertLoadOlderBtn();
        return;
      }

      if (rec.type === 'append') {
        let actuallyAddedCount = 0;
        rec.items.forEach(el => {
          if (el.classList.contains('message-container')) {
            const msgId = el.getAttribute('data-msg-id');
            const existingEl = msgId ? chatBox.querySelector(`.message-container[data-msg-id="${msgId}"]`) : null;
            if (existingEl) {
              if (!existingEl.querySelector('.message-avatar')) {
                const incomingAvatar = el.querySelector('.message-avatar');
                if (incomingAvatar) {
                  existingEl.insertBefore(incomingAvatar.cloneNode(true), existingEl.firstChild);
                }
              }
              return;
            }
            actuallyAddedCount++;
            if (isAutoPoll && chatFullyLoaded && !isFirstLoad) {
              const animClass = el.classList.contains('sent') ? 'msg-animate-sent' : 'msg-animate-received';
              el.classList.add(animClass);
              el.addEventListener('animationend', () => el.classList.remove(animClass), { once: true });
            }
          }
          chatBox.appendChild(el);
        });
        applyAdminBadges(); applyEmojiOnly(); attachImageLoadListeners();
        if (!gcViewingOlder) {
          if (isFirstLoad) {
            if (!isCachePaint) isFirstLoad = false;
            handleFirstLoadScroll(isCachePaint);
          } else if (wasAtBottom && !userScrolledUp && !isTouchDown && !isUserScrollingOrTouching && !window.replyJumpActive) {
            scrollToBottom(false, true, false);
          } else if (userScrolledUp || isTouchDown || isUserScrollingOrTouching || window.replyJumpActive) {
            if (actuallyAddedCount > 0) {
              showScrollIndicator(actuallyAddedCount);
            } else if (window.replyJumpActive) {
              showScrollIndicator(0);
            }
          }
        }
        if (gcHasMore && !document.getElementById('loadOlderBtn') && !document.getElementById('noMoreOlderNotice')) insertLoadOlderBtn();
        return;
      }

      // Full re-render (only when we truly can't reconcile, e.g. chat was cleared)
      const prevST = chatBox.scrollTop; const prevSH = chatBox.scrollHeight;
      const curMsgIdSet = new Set(
        Array.from(chatBox.querySelectorAll('.message-container[data-msg-id]'))
          .map(el => el.getAttribute('data-msg-id'))
      );
      const curKeySet = new Set(curKeys);
      const genuinelyNewCount = newMessages.filter(el => {
        if (!el.classList.contains('message-container')) return false;
        const msgId = el.getAttribute('data-msg-id');
        return msgId ? !curMsgIdSet.has(msgId) : !curKeySet.has(getMessageKey(el));
      }).length;
      chatBox.querySelectorAll('.message-container, .seen-indicator, .empty-chat, #noChatSelectedState, #loadOlderBtn, #noMoreOlderNotice').forEach(el => el.remove());
      
      // Deduplicate newMessages during full re-render using an off-DOM DocumentFragment
      const renderedIds = new Set();
      const frag = document.createDocumentFragment();
      newMessages.forEach(el => {
        if (el.classList.contains('message-container')) {
          const msgId = el.getAttribute('data-msg-id');
          if (msgId) {
            if (renderedIds.has(msgId)) return;
            renderedIds.add(msgId);
          }
        }
        frag.appendChild(el);
      });
      // Pre-process emoji truncation & classes off-DOM before layout
      applyEmojiOnly(frag);
      chatBox.appendChild(frag);
      applyAdminBadges(); attachImageLoadListeners();

      if (isFirstLoad) {
        if (!isCachePaint) isFirstLoad = false;
        handleFirstLoadScroll(isCachePaint);
      } else if (!gcViewingOlder) {
        if (wasAtBottom && !userScrolledUp && !isTouchDown && !isUserScrollingOrTouching && !window.replyJumpActive) {
          scrollToBottom(false, true, false);
        } else {
          chatBox.scrollTop = Math.max(0, prevST + chatBox.scrollHeight - prevSH);
          if ((userScrolledUp || isTouchDown || isUserScrollingOrTouching || window.replyJumpActive) && genuinelyNewCount > 0) {
            showScrollIndicator(genuinelyNewCount);
          } else if (window.replyJumpActive) {
            showScrollIndicator(0);
          }
        }
      }
      // Chat was rebuilt from scratch (e.g. cleared), so pagination state no longer applies
      gcCursor = data.nextCursor || '';
      if (wasAtBottom && !userScrolledUp && !isTouchDown && !isUserScrollingOrTouching) {
        gcViewingOlder = false;
      }
      if (gcHasMore && !document.getElementById('loadOlderBtn') && !document.getElementById('noMoreOlderNotice')) insertLoadOlderBtn();
    }

    let gcXhr = null;
    let globalChatPrefetchedData = null;
    let gcPrefetchPromise = null;

    function abortAnyInFlightChatXhrs() {
      if (chatXhr) {
        try { chatXhr.abort(); } catch(e) {}
        chatXhr = null;
        isLoadingChat = false;
      }
      if (gcXhr) {
        try { gcXhr.abort(); } catch(e) {}
        gcXhr = null;
        isLoadingGC = false;
      }
    }
    window.abortAnyInFlightChatXhrs = abortAnyInFlightChatXhrs;

    function prefetchGlobalChatSnapshot() {
      if (globalChatPrefetchedData && globalChatPrefetchedData.conv_id === 'global') return Promise.resolve(globalChatPrefetchedData);
      if (gcPrefetchPromise) return gcPrefetchPromise;

      gcPrefetchPromise = new Promise(function(resolve) {
        const xhr = new XMLHttpRequest();
        const targetConvId = 'global';
        const convParam = '&conv_id=' + encodeURIComponent(targetConvId);
        xhr.open('GET', 'load.php?before_uuid=&limit=' + INITIAL_LOAD + convParam, true);
        xhr.onload = function() {
          if (this.status === 200) {
            try {
              const parsed = JSON.parse(this.responseText);
              if (parsed && !parsed.conv_id) parsed.conv_id = targetConvId;
              globalChatPrefetchedData = parsed;
              if (typeof cacheGlobalChatSnapshot === 'function') {
                cacheGlobalChatSnapshot(globalChatPrefetchedData);
              }
            } catch(e) {}
          }
          resolve(globalChatPrefetchedData);
        };
        xhr.onerror = function() {
          resolve(null);
        };
        xhr.send();
      });
      return gcPrefetchPromise;
    }

    function speculateGlobalChatCard(cardElement) {
      if (typeof speculateChannelCard === 'function') {
        speculateChannelCard('global', cardElement || document.getElementById('globalChatItem'));
        return;
      }
      const el = cardElement || document.getElementById('globalChatItem');
      if (el && el.dataset.preloaded === 'true') return;
      if (globalChatPrefetchedData || gcPrefetchPromise) {
        if (el) el.dataset.preloaded = 'true';
        return;
      }
      if (el) el.dataset.preloaded = 'true';

      prefetchGlobalChatSnapshot();

      // Register Speculation Rules API rule dynamically for load.php
      if (typeof HTMLScriptElement !== 'undefined' && HTMLScriptElement.supports && HTMLScriptElement.supports('speculationrules')) {
        const url = 'load.php?conv_id=global&before_uuid=&limit=' + INITIAL_LOAD;
        const ruleId = 'speculation-rule-global-chat';
        if (!document.getElementById(ruleId)) {
          try {
            const ruleScript = document.createElement('script');
            ruleScript.id = ruleId;
            ruleScript.type = 'speculationrules';
            ruleScript.textContent = JSON.stringify({
              "prefetch": [
                {
                  "source": "list",
                  "urls": [url],
                  "eagerness": "immediate"
                }
              ]
            });
            document.head.appendChild(ruleScript);
          } catch (e) {}
        }
      }
    }
    window.speculateGlobalChatCard = speculateGlobalChatCard;

    function loadGlobalChat(isAutoPoll = false, loadOlderMode = false, force = false) {
      if (!isGlobalChat) return;

      const targetConvId = (typeof getActiveChannelConvId === 'function')
        ? getActiveChannelConvId()
        : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));

      if (!targetConvId) return;

      if (!loadOlderMode && !isAutoPoll) {
        // STRICT CHANNEL CHECK: only use prefetched data if its conv_id strictly matches targetConvId
        if (globalChatPrefetchedData && globalChatPrefetchedData.conv_id === targetConvId) {
          const data = globalChatPrefetchedData;
          if (typeof cacheGlobalChatSnapshot === 'function') cacheGlobalChatSnapshot(data);
          globalChatPrefetchedData = null;
          if (chatBox && chatBox.children.length === 0) {
            processGlobalChatData(data, false, true);
          }
        } else if (gcPrefetchPromise) {
          const p = gcPrefetchPromise;
          gcPrefetchPromise = null;
          p.then(function(data) {
            const curActive = (typeof getActiveChannelConvId === 'function') ? getActiveChannelConvId() : 'global';
            if (data && isGlobalChat && data.conv_id === curActive && curActive === targetConvId) {
              if (typeof cacheGlobalChatSnapshot === 'function') cacheGlobalChatSnapshot(data);
              if (chatBox && chatBox.children.length === 0) {
                processGlobalChatData(data, false, true);
              }
            }
          });
        }

        // Check if channelMessageCache has a snapshot for instant paint
        const cachedSnap = (typeof channelMessageCache !== 'undefined' && channelMessageCache.get)
          ? channelMessageCache.get(targetConvId)
          : null;
        if (cachedSnap && cachedSnap.html && chatBox && chatBox.children.length === 0) {
          processGlobalChatData(cachedSnap._raw || cachedSnap, false, true);
        }

        // Check if channelPrefetchPromises has an in-flight fetch for targetConvId
        if (typeof channelPrefetchPromises !== 'undefined' && channelPrefetchPromises.has(targetConvId)) {
          const cp = channelPrefetchPromises.get(targetConvId);
          cp.then(function(data) {
            const curActive = (typeof getActiveChannelConvId === 'function') ? getActiveChannelConvId() : 'global';
            if (data && isGlobalChat && curActive === targetConvId) {
              if (chatBox && chatBox.children.length === 0) {
                processGlobalChatData(data._raw || data, false, true);
              }
            }
          });
        }
      }

      if (isLoadingGC) {
        if (!force) return;
        if (gcXhr) {
          try { gcXhr.abort(); } catch(e) {}
          gcXhr = null;
        }
        isLoadingGC = false;
      }
      if (isAutoPoll && !loadOlderMode && (gcViewingOlder || window.replyJumpActive)) return;

      isLoadingGC = true;

      let cursor = '';
      if (loadOlderMode) {
        const oldestMsgEl = chatBox ? chatBox.querySelector('.message-container[data-msg-id]') : null;
        cursor = (oldestMsgEl ? oldestMsgEl.getAttribute('data-msg-id') : '') || gcCursor || '';
      }
      const limitParam = loadOlderMode ? BACKREAD_BATCH : INITIAL_LOAD;
      const convParam  = '&conv_id=' + encodeURIComponent(targetConvId);

      const xhr = new XMLHttpRequest();
      gcXhr = xhr;
      xhr.open('GET', 'load.php?before_uuid=' + encodeURIComponent(cursor)
                    + '&limit=' + limitParam
                    + convParam, true);
      xhr.onload = function() {
        isLoadingGC = false;
        if (gcXhr === xhr) gcXhr = null;
        if (loadOlderMode) hideBackreadTopLoader();
        if (this.status !== 200) return;
        if (!isGlobalChat) return;
        let data;
        try {
          let rawText = (this.responseText || '').trim();
          const firstBrace = rawText.indexOf('{');
          const lastBrace = rawText.lastIndexOf('}');
          if (firstBrace !== -1 && lastBrace !== -1 && lastBrace >= firstBrace) {
            rawText = rawText.substring(firstBrace, lastBrace + 1);
          }
          data = JSON.parse(rawText);
        } catch(e) {
          console.error('[Chatify] GlobalChat parse error:', e, this.responseText);
          return;
        }
        const currentActiveConvId = (typeof getActiveChannelConvId === 'function')
          ? getActiveChannelConvId()
          : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
        if (!data.conv_id || data.conv_id !== currentActiveConvId || currentActiveConvId !== targetConvId) return;
        if (!loadOlderMode && typeof cacheGlobalChatSnapshot === 'function') {
          cacheGlobalChatSnapshot(data);
        }
        processGlobalChatData(data, loadOlderMode, false, isAutoPoll);
      };
      xhr.onerror = function() {
        isLoadingGC = false;
        if (gcXhr === xhr) gcXhr = null;
        if (loadOlderMode) hideBackreadTopLoader();
      };
      xhr.send();
    }

    // ── loadChat: fetches from load_dm.php with pagination ────────────────────
    let chatXhr = null;

    function processChatData(data, requestedUser, loadOlderMode = false, isCachePaint = false, isAutoPoll = false) {
      if (isGlobalChat || !activeDM) return;
      if (requestedUser !== activeDM && (!activeDMAccountId || String(activeDMAccountId) !== String(requestedUser))) return;
      if (data && data.target_id && activeDMAccountId && Number(data.target_id) !== Number(activeDMAccountId)) return;
      if (typeof setNoChatSelected === 'function') setNoChatSelected(false);
      const newHtml = data.html || '';
      dmHasMore = data.hasMore || false;
      if (typeof data.readUpTo !== 'undefined' && data.readUpTo !== null) {
        let nextReadUpTo = data.readUpTo;
        if (dmReadUpTo && dmReadUpTo !== nextReadUpTo && chatBox) {
          const oldEl = chatBox.querySelector(`.message-container[data-msg-id="${dmReadUpTo}"]`);
          const newEl = chatBox.querySelector(`.message-container[data-msg-id="${nextReadUpTo}"]`);
          if (oldEl && newEl && (oldEl.compareDocumentPosition(newEl) & Node.DOCUMENT_POSITION_PRECEDING)) {
            nextReadUpTo = dmReadUpTo;
            if (typeof data === 'object' && data !== null) data.readUpTo = dmReadUpTo;
          }
        }
        dmReadUpTo = nextReadUpTo;
        if (typeof dmReadUpToMap !== 'undefined') {
          dmReadUpToMap.set(requestedUser, nextReadUpTo);
          if (activeDMAccountId) dmReadUpToMap.set(String(activeDMAccountId), nextReadUpTo);
        }
        if (typeof dmMessageCache !== 'undefined') {
          const cachedObj = dmMessageCache.get(requestedUser) || (activeDMAccountId ? (dmMessageCache.get('id_' + activeDMAccountId) || dmMessageCache.get(String(activeDMAccountId))) : null);
          if (cachedObj) {
            cachedObj.readUpTo = nextReadUpTo;
            if (cachedObj._raw) cachedObj._raw.readUpTo = nextReadUpTo;
          }
        }
      } else {
        const existingMarker = (typeof dmReadUpToMap !== 'undefined' && (dmReadUpToMap.get(requestedUser) || (activeDMAccountId && dmReadUpToMap.get(String(activeDMAccountId)))))
          ? (dmReadUpToMap.get(requestedUser) || (activeDMAccountId ? dmReadUpToMap.get(String(activeDMAccountId)) : null))
          : null;
        if (existingMarker) {
          dmReadUpTo = existingMarker;
          if (typeof data === 'object' && data !== null) data.readUpTo = existingMarker;
        } else {
          dmReadUpTo = null;
          if (typeof dmReadUpToMap !== 'undefined') {
            dmReadUpToMap.set(requestedUser, null);
            if (activeDMAccountId) dmReadUpToMap.set(String(activeDMAccountId), null);
          }
          if (typeof dmMessageCache !== 'undefined') {
            const cachedObj = dmMessageCache.get(requestedUser) || (activeDMAccountId ? (dmMessageCache.get('id_' + activeDMAccountId) || dmMessageCache.get(String(activeDMAccountId))) : null);
            if (cachedObj) {
              cachedObj.readUpTo = null;
              if (cachedObj._raw) cachedObj._raw.readUpTo = null;
            }
          }
        }
      }

      if (loadOlderMode) {
        shouldAutoScroll = false;
        userScrolledUp = true;
        dmCursor = data.nextCursor || '';
        dmViewingOlder = true;
        // Remove the seen indicator before DOM mutations — it will be
        // re-placed correctly when the next normal poll lands.
        const existingSeen = chatBox.querySelector('.seen-indicator');
        if (existingSeen) existingSeen.remove();

        const anchor = (typeof captureScrollAnchor === 'function') ? captureScrollAnchor() : (window.captureScrollAnchor ? window.captureScrollAnchor() : null);
        const prevScrollHeight = chatBox.scrollHeight;
        const prevScrollTop = chatBox.scrollTop;

        const temp = document.createElement('div');
        temp.innerHTML = newHtml;
        const oldItems = Array.from(temp.querySelectorAll('.message-container'));

        const existingIds = new Set(
          Array.from(chatBox.querySelectorAll('.message-container[data-msg-id]'))
            .map(el => el.getAttribute('data-msg-id'))
        );

        const frag = document.createDocumentFragment();
        const insertedItems = []; // only items actually inserted into DOM
        oldItems.forEach(el => {
          const msgId = el.getAttribute('data-msg-id');
          if (msgId && !existingIds.has(msgId)) {
            frag.appendChild(el);
            insertedItems.push(el);
          }
        });

        if (insertedItems.length === 0) {
          dmHasMore = false;
          showNoMoreOlderNotice();
          const restoreEmptyDmFn = (typeof restoreScrollAnchor === 'function') ? restoreScrollAnchor : (window.restoreScrollAnchor ? window.restoreScrollAnchor : null);
          if (anchor && restoreEmptyDmFn) restoreEmptyDmFn(anchor, []);
          return;
        }

        const insertRef = chatBox.querySelector('.message-container, .date-divider') || chatBox.firstChild;
        if (insertRef) {
          chatBox.insertBefore(frag, insertRef);
        } else {
          chatBox.appendChild(frag);
        }

        if (!dmHasMore) showNoMoreOlderNotice();
        applyAdminBadges();
        applyEmojiOnly();

        const restoreFn = (typeof restoreScrollAnchor === 'function') ? restoreScrollAnchor : (window.restoreScrollAnchor ? window.restoreScrollAnchor : null);
        if (anchor && restoreFn) {
          restoreFn(anchor, insertedItems);
        } else {
          const safePrevScrollTop = Math.max(0, prevScrollTop);
          const heightDiff = chatBox.scrollHeight - prevScrollHeight;
          if (heightDiff > 0) {
            chatBox.scrollTop = safePrevScrollTop + heightDiff;
          }
        }

        trimWindowFromBottom(MAX_WINDOW);
        if (dmHasMore && !document.getElementById('loadOlderBtn')) insertLoadOlderBtn();
        attachImageLoadListeners();
        updateSeenIndicator();
        return;
      }

      if (!newHtml.trim()) {
        chatBox.innerHTML = '<div class="empty-chat"><p>No messages yet. Send a message to start the conversation!</p></div>';
        isFirstLoad = false;
        if (!isCachePaint) cacheDmSnapshot(requestedUser, data);
        return;
      }

      // Snapshot this page for instant paint next time this conversation is
      // opened (see dmMessageCache / selectDM in app-part1.js). Cached
      // before the reconcile branches below so every outcome (nochange,
      // append, full re-render) leaves the cache in sync with what's now
      // authoritative from the server.
      if (!isCachePaint) {
        cacheDmSnapshot(requestedUser, data);
      }

      const wasAtBottom = isAtBottom();
      if (dmCursor === '') dmCursor = data.nextCursor || '';
      const temp = document.createElement('div');
      temp.innerHTML = newHtml;
      const newMessages     = Array.from(temp.querySelectorAll('.message-container, .empty-chat'));
      const currentMessages = Array.from(chatBox.querySelectorAll('.message-container:not([data-sending-uid]):not([data-upload-uid]), .empty-chat'));
      const newKeys = newMessages.map(getMessageKey);
      const curKeys = currentMessages.map(getMessageKey);

      const rec = reconcilePoll(newMessages, currentMessages, newKeys, curKeys);
      if (typeof syncReactionsFromNewHtml === 'function') syncReactionsFromNewHtml(newMessages);

      if (rec.type === 'nochange') {
        applyEmojiOnly();
        updateSeenIndicator();
        if (isFirstLoad) {
          if (!isCachePaint) isFirstLoad = false;
          handleFirstLoadScroll(isCachePaint);
        }
        if (!isCachePaint && activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) markRead(activeDM);
        if (dmHasMore && !document.getElementById('loadOlderBtn') && !document.getElementById('noMoreOlderNotice')) insertLoadOlderBtn();
        return;
      }

      if (rec.type === 'append') {
        let actuallyAddedCount = 0;
        rec.items.forEach(el => {
          if (el.classList.contains('message-container')) {
            const msgId = el.getAttribute('data-msg-id');
            const existingEl = msgId ? chatBox.querySelector(`.message-container[data-msg-id="${msgId}"]`) : null;
            if (existingEl) {
              if (!existingEl.querySelector('.message-avatar')) {
                const incomingAvatar = el.querySelector('.message-avatar');
                if (incomingAvatar) {
                  existingEl.insertBefore(incomingAvatar.cloneNode(true), existingEl.firstChild);
                }
              }
              return;
            }
            actuallyAddedCount++;
            if (isAutoPoll && chatFullyLoaded && !isFirstLoad) {
              const animClass = el.classList.contains('sent') ? 'msg-animate-sent' : 'msg-animate-received';
              el.classList.add(animClass);
              el.addEventListener('animationend', () => el.classList.remove(animClass), { once: true });
            }
          }
          chatBox.appendChild(el);
        });
        if (actuallyAddedCount > 0) {
          const emptyChatEl = chatBox.querySelector('.empty-chat, #noChatSelectedState');
          if (emptyChatEl) emptyChatEl.remove();
        }
        applyAdminBadges(); applyEmojiOnly(); attachImageLoadListeners();
        updateSeenIndicator();
        // Only trim oldest messages from the top when the user is NOT backreading.
        if (!dmViewingOlder) {
          if (isFirstLoad) {
            if (!isCachePaint) isFirstLoad = false;
            handleFirstLoadScroll(isCachePaint);
          } else if (wasAtBottom && !userScrolledUp && !isTouchDown && !isUserScrollingOrTouching && !window.replyJumpActive) {
            scrollToBottom(false, true, false);
          } else if (userScrolledUp || isTouchDown || isUserScrollingOrTouching || window.replyJumpActive) {
            if (actuallyAddedCount > 0) {
              showScrollIndicator(actuallyAddedCount);
            } else if (window.replyJumpActive) {
              showScrollIndicator(0);
            }
          }
        }
        if (!isCachePaint && activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) markRead(activeDM);
        if (dmHasMore && !document.getElementById('loadOlderBtn') && !document.getElementById('noMoreOlderNotice')) insertLoadOlderBtn();
        return;
      }

      // Full re-render (only when we truly can't reconcile, e.g. chat was cleared)
      const prevSTF = chatBox.scrollTop; const prevSHF = chatBox.scrollHeight;
      const curMsgIdSetF = new Set(
        Array.from(chatBox.querySelectorAll('.message-container[data-msg-id]'))
          .map(el => el.getAttribute('data-msg-id'))
      );
      const curKeySetF = new Set(curKeys);
      const genuinelyNewCountF = newMessages.filter(el => {
        if (!el.classList.contains('message-container')) return false;
        const msgId = el.getAttribute('data-msg-id');
        return msgId ? !curMsgIdSetF.has(msgId) : !curKeySetF.has(getMessageKey(el));
      }).length;
      chatBox.querySelectorAll('.message-container, .seen-indicator, .empty-chat, #noChatSelectedState, #loadOlderBtn, #noMoreOlderNotice').forEach(el => el.remove());
      
      const renderedIdsF = new Set();
      const fragF = document.createDocumentFragment();
      newMessages.forEach(el => {
        if (el.classList.contains('message-container')) {
          const msgId = el.getAttribute('data-msg-id');
          if (msgId) {
            if (renderedIdsF.has(msgId)) return;
            renderedIdsF.add(msgId);
          }
        }
        fragF.appendChild(el);
      });
      // Pre-process emoji truncation & classes off-DOM before layout
      applyEmojiOnly(fragF);
      chatBox.appendChild(fragF);
      
      applyAdminBadges(); attachImageLoadListeners();
      updateSeenIndicator();
      
      if (isFirstLoad) {
        if (!isCachePaint) isFirstLoad = false;
        handleFirstLoadScroll(isCachePaint);
      } else if (!dmViewingOlder) {
        if (wasAtBottom && !userScrolledUp && !isTouchDown && !isUserScrollingOrTouching && !window.replyJumpActive) {
          scrollToBottom(false, true, false);
        } else {
          chatBox.scrollTop = Math.max(0, prevSTF + chatBox.scrollHeight - prevSHF);
          if ((userScrolledUp || isTouchDown || isUserScrollingOrTouching || window.replyJumpActive) && genuinelyNewCountF > 0) {
            showScrollIndicator(genuinelyNewCountF);
          } else if (window.replyJumpActive) {
            showScrollIndicator(0);
          }
        }
      }
      if (!isCachePaint && activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) markRead(activeDM);
      updateSeenIndicator();
      dmCursor = data.nextCursor || '';
      if (wasAtBottom && !userScrolledUp && !isTouchDown && !isUserScrollingOrTouching) {
        dmViewingOlder = false;
      }
      if (dmHasMore && !document.getElementById('loadOlderBtn') && !document.getElementById('noMoreOlderNotice')) insertLoadOlderBtn();
    }

    function loadChat(isAutoPoll = false, loadOlderMode = false, force = false) {
      if (isAdminAllChatsView || activeAdminConv) return;
      if (!activeDM && !activeDMAccountId) return;
      if (!activeDM && activeDMAccountId) {
        activeDM = String(activeDMAccountId);
      }
      if (isAutoPoll && !loadOlderMode && (dmViewingOlder || window.replyJumpActive)) return;

      // Consume preloaded snapshot from hover cache if available on initial open for instant paint,
      // but do NOT return early so we still perform background fetch from load_dm.php to reconcile new messages.
      if (!loadOlderMode && !isAutoPoll) {
        const idKey = (activeDMAccountId && Number(activeDMAccountId) > 0) ? ('id_' + activeDMAccountId) : null;
        const strIdKey = (activeDMAccountId && Number(activeDMAccountId) > 0) ? String(activeDMAccountId) : null;
        const userKey = activeDM || null;

        let cachedData = null;
        if (idKey && dmMessageCache.has(idKey)) {
          cachedData = dmMessageCache.get(idKey);
        } else if (strIdKey && dmMessageCache.has(strIdKey)) {
          cachedData = dmMessageCache.get(strIdKey);
        } else if (userKey && dmMessageCache.has(userKey)) {
          cachedData = dmMessageCache.get(userKey);
        }

        if (cachedData && cachedData._raw) {
          processChatData(cachedData._raw, userKey || strIdKey, false, true);
        } else {
          const fetchKey = idKey || userKey;
          if (fetchKey && window.dmPrefetchPromises && window.dmPrefetchPromises.has(fetchKey)) {
            const requestedPartner = activeDMAccountId ? Number(activeDMAccountId) : activeDM;
            window.dmPrefetchPromises.get(fetchKey).then(function() {
              const currentPartner = activeDMAccountId ? Number(activeDMAccountId) : activeDM;
              if (requestedPartner === currentPartner) {
                const fresh = (idKey && dmMessageCache.get(idKey)) || (strIdKey && dmMessageCache.get(strIdKey)) || (userKey && dmMessageCache.get(userKey));
                if (fresh && fresh._raw && chatBox && chatBox.children.length === 0) {
                  processChatData(fresh._raw, userKey || strIdKey, false, true);
                }
              }
            });
          }
        }
      }

      if (isLoadingChat) {
        if (!force) return;
        if (chatXhr) chatXhr.abort();
        isLoadingChat = false;
      }
      isLoadingChat = true;

      const requestedUser = activeDM;
      let cursor = '';
      if (loadOlderMode) {
        const oldestMsgEl = chatBox ? chatBox.querySelector('.message-container[data-msg-id]') : null;
        cursor = (oldestMsgEl ? oldestMsgEl.getAttribute('data-msg-id') : '') || dmCursor || '';
      }
      const limitParam = loadOlderMode ? BACKREAD_BATCH : INITIAL_LOAD;
      const targetIdParam = (activeDMAccountId && Number(activeDMAccountId) > 0) ? Number(activeDMAccountId) : 0;
      const targetUserParam = activeDM || (activeDMAccountId ? String(activeDMAccountId) : '');
      const url = 'load_dm.php?target_id=' + encodeURIComponent(targetIdParam)
                + '&target_user=' + encodeURIComponent(targetUserParam)
                + '&before_uuid=' + encodeURIComponent(cursor)
                + '&limit=' + limitParam;

      const xhr = new XMLHttpRequest();
      chatXhr = xhr;
      xhr.open('GET', url, true);
      xhr.onload = function () {
        isLoadingChat = false;
        if (chatXhr === xhr) chatXhr = null;
        // Unconditional: covers the stale-response case too (user backread
        // fast then switched chats before this landed) so the spinner never
        // gets left stranded at the top of whatever chat is now open.
        if (loadOlderMode) hideBackreadTopLoader();
        if (this.status !== 200) {
          if (!loadOlderMode && chatBox && !chatBox.querySelector('.message-container')) {
            chatBox.innerHTML = '<div class="empty-chat"><p>Unable to load conversation. Please try again.</p></div>';
          }
          return;
        }
        if (requestedUser !== activeDM && (!activeDMAccountId || String(activeDMAccountId) !== String(requestedUser))) return;
        let data;
        try {
          let rawText = (this.responseText || '').trim();
          const firstBrace = rawText.indexOf('{');
          const lastBrace = rawText.lastIndexOf('}');
          if (firstBrace !== -1 && lastBrace !== -1 && lastBrace >= firstBrace) {
            rawText = rawText.substring(firstBrace, lastBrace + 1);
          }
          data = JSON.parse(rawText);
        } catch(e) {
          console.error('[Chatify] DM parse error:', e, this.responseText);
          if (!loadOlderMode && chatBox && !chatBox.querySelector('.message-container')) {
            chatBox.innerHTML = '<div class="empty-chat"><p>Unable to parse conversation data.</p></div>';
          }
          return;
        }
        processChatData(data, requestedUser, loadOlderMode, false, isAutoPoll);
      };
      xhr.onerror = function() {
        isLoadingChat = false;
        if (chatXhr === xhr) chatXhr = null;
        if (loadOlderMode) hideBackreadTopLoader();
        if (!loadOlderMode && chatBox && !chatBox.querySelector('.message-container')) {
          chatBox.innerHTML = '<div class="empty-chat"><p>Network error loading conversation.</p></div>';
        }
      };
      xhr.send();
    }

    function loadOlderMessages() {
      shouldAutoScroll = false;
      userScrolledUp = true;
      showBackreadTopLoader();
      if (activeAdminConv || isAdminAllChatsView) {
        if (activeAdminConv) loadAdminConv(activeAdminConv, false, true);
      } else if (isGlobalChat) {
        loadGlobalChat(false, true);
      } else if (activeDM) {
        loadChat(false, true);
      }
    }

    function deleteChat() {
      const secret = secretInput.value.trim();
      
      if (!secret) {
        secretError.style.display = 'block';
        secretError.textContent = 'Please enter secret key';
        secretError.style.color = 'red';
        secretInput.focus();
        return;
      }

      // Close the confirmation modal immediately and swap in the clearing
      // progress modal, matching the file-upload progress flow.
      closeModal();
      showClearingModal('Clearing conversation...');

      // Force the browser to paint the 0% frame before we start mutating
      // the bar. Without this, on a very fast (e.g. local) response the
      // "show modal" + "animate" + "close modal" calls can all happen
      // inside the same tick and the browser never actually renders a
      // frame in between — the modal opens and closes in one paint cycle,
      // which looks indistinguishable from "never showed up" even though
      // the DOM technically went through the motions.
      const clearingModalEl = document.getElementById('clearingChatModal');
      if (clearingModalEl) void clearingModalEl.offsetHeight;

      const clearingStartedAt = Date.now();
      const CLEARING_MIN_VISIBLE_MS = 900; // guarantee the modal is on screen long enough to register

      // There's no real byte-progress for this request (it's a tiny POST),
      // so fake a smooth climb toward 90% while it's in flight, the same
      // way upload.php's request is padded to feel alive. It snaps to 100%
      // only once the server actually confirms success AND the minimum
      // visible duration above has elapsed.
      let clearingProgress = 0;
      const clearingInterval = setInterval(function() {
        clearingProgress += (90 - clearingProgress) * 0.15;
        if (clearingProgress > 89) clearingProgress = 89;
        updateClearingProgress(clearingProgress);
      }, 100);

      function finishClearingSuccess() {
        const elapsed = Date.now() - clearingStartedAt;
        const remaining = Math.max(0, CLEARING_MIN_VISIBLE_MS - elapsed);
        setTimeout(function() {
          updateClearingProgress(100);
          setTimeout(closeClearingModal, 300);
        }, remaining);
      }

      function finishClearingError(message) {
        const elapsed = Date.now() - clearingStartedAt;
        const remaining = Math.max(0, CLEARING_MIN_VISIBLE_MS - elapsed);
        setTimeout(function() {
          closeClearingModal();
          if (confirmModal) {
            confirmModal.classList.add('active');
            document.body.style.overflow = 'hidden';
          }
          secretError.style.display = 'block';
          secretError.textContent = message;
          secretError.style.color = 'red';
        }, remaining);
      }

      const xhr = new XMLHttpRequest();
      xhr.open("POST", "delete_dm.php", true);
      xhr.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
      xhr.onload = function () {
        clearInterval(clearingInterval);

        if (this.status === 200) {
          shouldAutoScroll = true;
          userScrolledUp = false;
          window.replyJumpActive = false;
          hideScrollIndicator(true);
          // Capture conv identifiers before resetToHome() nulls them
          const clearedDM       = activeDM;
          const clearedDMAccId  = activeDMAccountId;
          if (clearedDM) dmMessageCache.delete(clearedDM); // this conversation's snapshot is now stale
          if (clearedDMAccId) {
            dmMessageCache.delete('id_' + clearedDMAccId);
            dmMessageCache.delete(String(clearedDMAccId));
          }
          const clearedAdminConv = activeAdminConv;
          const clearedGlobal   = isGlobalChat;

          if (clearedGlobal) {
            globalChatCache = null;
            if (typeof globalChatPrefetchedData !== 'undefined') globalChatPrefetchedData = null;
            gcCursor = '';
            gcViewingOlder = false;
            removePaginationBtn();
            chatBox.innerHTML = '<div class="empty-chat"></div>';
            isFirstLoad = true;
            chatFullyLoaded = false;
            isLoadingGC = false;
            loadGlobalChat(false, false, true);
          } else if (clearedAdminConv) {
            if (clearedAdminConv === 'global' || clearedAdminConv.startsWith('office_')) {
              chatBox.innerHTML = '<div class="empty-chat"></div>';
              isFirstLoad = true;
              chatFullyLoaded = false;
              isLoadingAdminConv = false;
              loadAdminConv(clearedAdminConv, false);
            } else if (clearedAdminConv.startsWith('gc_')) {
              // Custom GC spy mode clear — reset all loading flags before reloading
              chatBox.innerHTML = '<div class="empty-chat"></div>';
              isFirstLoad = true;
              chatFullyLoaded = false;
              isLoadingAdminConv = false;
              if (typeof adminConvXhr !== 'undefined' && adminConvXhr) {
                try { adminConvXhr.abort(); } catch(e) {}
                adminConvXhr = null;
              }
              adminConvCursor = '';
              adminConvHasMore = false;
              adminConvViewingOlder = false;
              // Immediately update spy list item count in memory
              if (typeof adminSpyConvs !== 'undefined' && Array.isArray(adminSpyConvs)) {
                const foundConv = adminSpyConvs.find(c => c.convId === clearedAdminConv);
                if (foundConv) {
                  foundConv.msgCount = 0;
                  if (typeof renderAdminConvs === 'function') renderAdminConvs();
                }
              }
              loadAdminConv(clearedAdminConv, false);
              // Refresh the admin convs list from server so the message count updates
              if (typeof window.fetchAdminConvs === 'function' && window.adminSpyTargetUser) {
                window.fetchAdminConvs('', 0, false, window.adminSpyTargetUser.account_id);
              } else if (typeof window.fetchAdminConvs === 'function') {
                const _adminQ = document.getElementById('adminSearchInput');
                if (_adminQ && _adminQ.value.trim() !== '') window.fetchAdminConvs(_adminQ.value.trim(), 0, false, 0);
              }
            } else {
              chatBox.innerHTML = '<div class="empty-chat"></div>';
              isLoadingAdminConv = false;
              loadAdminConv(clearedAdminConv, false);
              fetchUsers();
            }
          } else if (typeof resetToHome === 'function') {
            resetToHome();
          } else {
            if (clearedDM) {
              loadChat();
            }
          }

          // Broadcast the clear so every other connected client (the other
          // party in the DM, or any other user in Global/Office GC) refreshes
          // immediately instead of showing stale messages until their next poll/reload.
          if (ws && ws.readyState === WebSocket.OPEN) {
            if (clearedGlobal) {
              const targetConvId = (typeof getActiveChannelConvId === 'function')
                ? getActiveChannelConvId()
                : (window.activeChannel === 'office' ? (window.currentOfficeInfo && window.currentOfficeInfo.conv_id) : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
              const isCustomGcClear = targetConvId && targetConvId.startsWith('gc_');
              const isOfficeClear   = targetConvId && targetConvId.startsWith('office_');
              ws.send(JSON.stringify({
                type: 'chat_cleared',
                chat_type: isCustomGcClear ? 'custom_gc' : (isOfficeClear ? 'office_gc' : 'global'),
                conv_id: targetConvId || 'global',
                office_id: isOfficeClear ? (window.currentOfficeInfo && window.currentOfficeInfo.office_id) : null,
                sender_id: wsConfig.accountId
              }));
            } else if (clearedDM && clearedDMAccId) {
              const myId = wsConfig.accountId;
              ws.send(JSON.stringify({
                type: 'chat_cleared',
                chat_type: 'private',
                recipient_id: clearedDMAccId,
                conv_id: `${Math.min(myId, clearedDMAccId)}_${Math.max(myId, clearedDMAccId)}`,
                user_a: Math.min(myId, clearedDMAccId),
                user_b: Math.max(myId, clearedDMAccId)
              }));
            } else if (clearedAdminConv) {
              if (clearedAdminConv === 'global' || clearedAdminConv.startsWith('office_')) {
                const targetOfficeId = clearedAdminConv.startsWith('office_') ? parseInt(clearedAdminConv.replace('office_', ''), 10) : null;
                ws.send(JSON.stringify({
                  type: 'chat_cleared',
                  chat_type: targetOfficeId ? 'office_gc' : 'global',
                  conv_id: clearedAdminConv,
                  office_id: targetOfficeId,
                  sender_id: wsConfig.accountId
                }));
              } else if (clearedAdminConv.startsWith('gc_')) {
                ws.send(JSON.stringify({
                  type: 'chat_cleared',
                  chat_type: 'custom_gc',
                  conv_id: clearedAdminConv,
                  sender_id: wsConfig.accountId
                }));
              } else {
                const clearedParts = clearedAdminConv.split('_').map(Number);
                ws.send(JSON.stringify({
                  type: 'chat_cleared',
                  chat_type: 'admin_conv',
                  conv_id: clearedAdminConv,
                  user_a: clearedParts[0],
                  user_b: clearedParts[1]
                }));
              }
            }
          }

          // Reset secret input
          secretInput.value = '';
          secretError.style.display = 'none';

          finishClearingSuccess();
        } else {
          finishClearingError('Error: ' + this.responseText);
        }
      };
      xhr.onerror = function() {
        clearInterval(clearingInterval);
        finishClearingError('Network error — please try again');
      };

      let params = "secret=" + encodeURIComponent(secret);
      if (isGlobalChat) {
        const targetConvId = (typeof getActiveChannelConvId === 'function')
          ? getActiveChannelConvId()
          : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
        // Custom GC — do NOT send global=1, just send the gc_ conv_id directly
        if (targetConvId && targetConvId.startsWith('gc_')) {
          params += "&conv_id=" + encodeURIComponent(targetConvId);
        } else {
          params += "&global=1";
          params += "&conv_id=" + encodeURIComponent(targetConvId);
        }
      } else if (activeDMAccountId) {
        params += "&target_id=" + encodeURIComponent(activeDMAccountId) + "&target_user=" + encodeURIComponent(activeDM);
      } else if (activeDM) {
        params += "&target_user=" + encodeURIComponent(activeDM);
      } else if (activeAdminConv) {
        // Custom GC spy mode — send conv_id directly (no global flag)
        params += "&conv_id=" + encodeURIComponent(activeAdminConv);
      }
      xhr.send(params);
    }

    // ── Clearing Chat Progress Modal Controls (mirrors the upload progress modal) ──
    function showClearingModal(label) {
      const modal = document.getElementById('clearingChatModal');
      const labelEl = document.getElementById('clearingChatLabel');
      const bar = document.getElementById('clearingChatProgressBar');
      const text = document.getElementById('clearingChatProgressText');

      if (!modal) {
        // If this fires, #clearingChatModal isn't in the DOM — almost always
        // means index.php wasn't redeployed/refreshed with the updated markup.
        console.error('[clearChat] #clearingChatModal not found in DOM — is index.php up to date?');
        return;
      }

      if (labelEl) labelEl.textContent = label || 'Clearing conversation...';
      if (bar) bar.style.width = '0%';
      if (text) text.textContent = '0%';

      modal.style.display = 'flex';
      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }

    function updateClearingProgress(percent) {
      const bar = document.getElementById('clearingChatProgressBar');
      const text = document.getElementById('clearingChatProgressText');
      const p = Math.min(100, Math.max(0, Math.round(percent)));
      if (bar) bar.style.width = p + '%';
      if (text) text.textContent = p + '%';
    }

    function closeClearingModal() {
      const modal = document.getElementById('clearingChatModal');
      if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
      }
      document.body.style.overflow = '';
    }

    function showModal() {
      // Check if user is admin before showing modal
      if (!isAdmin) {
        alert("Only administrators can clear the chat.");
        return;
      }
      
      if (!activeDM && !activeAdminConv && !isGlobalChat) {
        alert("Please select a conversation to clear first.");
        return;
      }
      
      if (confirmModal) {
        confirmModal.classList.add('active');
        document.body.style.overflow = 'hidden';
        secretInput.value = '';
        secretError.style.display = 'none';
        confirmClear.disabled = true;
        setTimeout(() => secretInput.focus(), 200);
      }
    }

    function closeModal() {
      if (confirmModal) {
        confirmModal.classList.remove('active');
        document.body.style.overflow = '';
      }
    }

    // =========================================================================
    // "/backup" — explicit, job-tracked full backup (separate from /clear)
    // =========================================================================

    // Module-level state so polling survives the progress modal being closed
    // or "backgrounded" — the whole point is the backup keeps going and the
    // admin can check back in on it.
    let backupJobId = null;
    let backupPollTimer = null;
    let backupFakeProgress = 0;
    let backupFakeProgressTimer = null;

    function showBackupConfirmModal() {
      if (!isAdmin) {
        alert("Only administrators can run a backup.");
        return;
      }
      const modal = document.getElementById('backupConfirmModal');
      const secretInputEl = document.getElementById('backupSecretInput');
      const secretErrorEl = document.getElementById('backupSecretError');
      const confirmBtn = document.getElementById('confirmBackup');
      if (!modal) return;

      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      if (secretInputEl) secretInputEl.value = '';
      if (secretErrorEl) secretErrorEl.style.display = 'none';
      if (confirmBtn) confirmBtn.disabled = true;
      setTimeout(() => secretInputEl && secretInputEl.focus(), 200);
    }

    function closeBackupConfirmModal() {
      const modal = document.getElementById('backupConfirmModal');
      if (modal) {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
      }
      document.body.style.overflow = '';
    }

    function showBackupProgressModal() {
      const modal = document.getElementById('backupChatModal');
      const bar = document.getElementById('backupChatProgressBar');
      const text = document.getElementById('backupChatProgressText');
      const label = document.getElementById('backupChatLabel');
      if (!modal) return;

      if (label) label.textContent = 'Backup in progress...';
      if (bar) bar.style.width = '0%';
      if (text) text.textContent = '0%';

      modal.style.display = 'flex';
      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }

    function updateBackupProgress(percent) {
      const bar = document.getElementById('backupChatProgressBar');
      const text = document.getElementById('backupChatProgressText');
      const p = Math.min(100, Math.max(0, Math.round(percent)));
      if (bar) bar.style.width = p + '%';
      if (text) text.textContent = p + '%';
    }

    function closeBackupProgressModal() {
      const modal = document.getElementById('backupChatModal');
      if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
      }
      document.body.style.overflow = '';
    }

    function showBackupAlreadyDoneModal() {
      const modal = document.getElementById('backupAlreadyDoneModal');
      if (!modal) return;
      modal.style.display = 'flex';
      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }

    function closeBackupAlreadyDoneModal() {
      const modal = document.getElementById('backupAlreadyDoneModal');
      if (modal) {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
        modal.style.display = 'none';
      }
      document.body.style.overflow = '';
    }

    function stopBackupPolling() {
      if (backupPollTimer) { clearInterval(backupPollTimer); backupPollTimer = null; }
      if (backupFakeProgressTimer) { clearInterval(backupFakeProgressTimer); backupFakeProgressTimer = null; }
    }

    // There's no per-row progress from the server (it's a single INSERT...SELECT),
    // so — EXACT same trick as the clear-chat modal — fake a smooth climb toward
    // 90% while the job is "running" (same 0.15 easing factor, same 100ms tick,
    // same 89% cap), and only snap to 100% once backup_status.php actually
    // reports status=completed, respecting the same minimum-visible-time before
    // closing so it never looks like it flashed and vanished.
    const BACKUP_MIN_VISIBLE_MS = 900;
    let backupStartedAt = 0;

    function finishBackupSuccess(rowsBackedUp) {
      const elapsed = Date.now() - backupStartedAt;
      const remaining = Math.max(0, BACKUP_MIN_VISIBLE_MS - elapsed);
      setTimeout(function() {
        updateBackupProgress(100);
        const label = document.getElementById('backupChatLabel');
        if (label) label.textContent = 'Backup complete (' + rowsBackedUp + ' messages archived)';
        setTimeout(closeBackupProgressModal, 300);
      }, remaining);
    }

    // Mirrors finishClearingError()'s pattern: close the progress modal and
    // reopen the confirm modal with the error shown inline, instead of a
    // separate background/error indicator.
    function finishBackupError(message) {
      const elapsed = Date.now() - backupStartedAt;
      const remaining = Math.max(0, BACKUP_MIN_VISIBLE_MS - elapsed);
      setTimeout(function() {
        closeBackupProgressModal();
        const modal = document.getElementById('backupConfirmModal');
        const secretErrorEl = document.getElementById('backupSecretError');
        if (modal) {
          modal.classList.add('active');
          modal.setAttribute('aria-hidden', 'false');
          document.body.style.overflow = 'hidden';
        }
        if (secretErrorEl) {
          secretErrorEl.style.display = 'block';
          secretErrorEl.textContent = message;
          secretErrorEl.style.color = 'red';
        }
      }, remaining);
    }

    function startBackupPolling(jobId) {
      backupJobId = jobId;
      backupFakeProgress = 0;
      backupStartedAt = Date.now();
      stopBackupPolling();

      backupFakeProgressTimer = setInterval(function() {
        backupFakeProgress += (90 - backupFakeProgress) * 0.15;
        if (backupFakeProgress > 89) backupFakeProgress = 89;
        updateBackupProgress(backupFakeProgress);
      }, 100);

      backupPollTimer = setInterval(function() {
        const xhr = new XMLHttpRequest();
        xhr.open('GET', 'backup_status.php?job_id=' + encodeURIComponent(jobId), true);
        xhr.onload = function() {
          if (this.status !== 200) return;
          let res;
          try { res = JSON.parse(this.responseText); } catch (e) { return; }
          if (!res || !res.ok) return;

          if (res.status === 'completed') {
            stopBackupPolling();
            finishBackupSuccess(res.rows_backed_up);
          } else if (res.status === 'failed') {
            stopBackupPolling();
            finishBackupError('Backup failed: ' + (res.error || 'unknown error'));
          }
          // status === 'running' → keep polling, keep faking progress
        };
        xhr.send();
      }, 1500);
    }

    function runBackup() {
      const secretInputEl = document.getElementById('backupSecretInput');
      const secretErrorEl = document.getElementById('backupSecretError');
      const secret = secretInputEl ? secretInputEl.value.trim() : '';

      if (!secret) {
        if (secretErrorEl) {
          secretErrorEl.style.display = 'block';
          secretErrorEl.textContent = 'Please enter secret key';
          secretErrorEl.style.color = 'red';
        }
        if (secretInputEl) secretInputEl.focus();
        return;
      }

      closeBackupConfirmModal();
      showBackupProgressModal();
      backupStartedAt = Date.now(); // so an immediate failure still respects BACKUP_MIN_VISIBLE_MS

      const xhr = new XMLHttpRequest();
      xhr.open('POST', 'backup_dm.php', true);
      xhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
      xhr.onload = function() {
        if (this.status !== 200) {
          finishBackupError('Could not start backup: ' + this.responseText);
          return;
        }
        let res;
        try { res = JSON.parse(this.responseText); } catch (e) { res = null; }
        if (!res || !res.ok) {
          finishBackupError('Could not start backup: ' + (res && res.error ? res.error : 'unknown error'));
          return;
        }
        if (res.already_backed_up) {
          closeBackupProgressModal();
          showBackupAlreadyDoneModal();
          return;
        }
        if (!res.job_id) {
          finishBackupError('Could not start backup: ' + (res.error || 'unknown error'));
          return;
        }
        startBackupPolling(res.job_id);
      };
      xhr.onerror = function() {
        finishBackupError('Network error — please try again');
      };
      xhr.send('secret=' + encodeURIComponent(secret));

      if (secretInputEl) secretInputEl.value = '';
      if (secretErrorEl) secretErrorEl.style.display = 'none';
    }

    // Counter for unique sending-indicator IDs (supports rapid-fire sends)
    let sendingUidCounter = 0;

    // loadChat wrapper that forces a fresh load even if one is in-flight.
    // Used by send confirmations so we never miss a message after rapid sends.
    // NOTE: must pass force=true through to loadChat() itself — previously
    // this only reset isLoadingChat locally but still called loadChat() with
    // its default force=false, so if another load was still in flight at the
    // exact moment this ran (e.g. a rapid second image send, or a poll
    // landing mid-fetch), loadChat()'s own in-flight guard would silently
    // drop THIS call instead of aborting-and-retrying. That dropped call is
    // what was supposed to render the attachment and trigger markRead() —
    // so the message could sit unrendered/unread-marked despite the chat
    // being open.
    let _loadChatForcedTimer = null;
    function loadChatForced() {
      if (typeof dmMessageCache !== 'undefined') {
        if (activeDM) dmMessageCache.delete(activeDM);
        if (activeDMAccountId) {
          dmMessageCache.delete('id_' + activeDMAccountId);
          dmMessageCache.delete(String(activeDMAccountId));
        }
      }
      if (_loadChatForcedTimer) clearTimeout(_loadChatForcedTimer);
      _loadChatForcedTimer = setTimeout(function() {
        _loadChatForcedTimer = null;
        loadChat(false, false, true);
      }, 40);
    }

    // Event Letters
    document.getElementById("chatForm").addEventListener("submit", function (e) {
      e.preventDefault();

      // ── Super Admin chat command: "/clear" ──────────────────────────────────
      // Intercepted before anything else (including the admin-spy-mode early
      // return below) so that "/clear" works while Spy Mode is open on a
      // conversation. The command is never sent as a message, never appended to
      // history, and never broadcast — it just opens the existing confirmation
      // modal. All real permission checks still happen server-side exactly as
      // before (validate_secret.php / delete_dm.php via Auth::isAdmin()); this
      // is purely an alternate way to trigger the modal.
      if (isAdmin) {
        const cmd = messageInput.value.trim().toLowerCase();
        if (cmd === '/clear') {
          resetMessageInputVisualState();
          messageInput.style.height = 'auto';
          showModal();
          return;
        }

        // ── Super Admin chat command: "/backup" ──────────────────────────
        // Opens the backup confirmation modal. Unlike "/clear" this isn't
        // tied to a specific conversation — it always backs up everything,
        // so it deliberately has NO activeDM/activeAdminConv/isGlobalChat
        // requirement anywhere in its path. Works from a totally empty
        // "no conversation selected" screen as long as the admin can type
        // into the message box and hit send.
        if (isAdmin && cmd === '/backup') {
          resetMessageInputVisualState();
          messageInput.style.height = 'auto';
          showBackupConfirmModal();
          return;
        }
      }

      if (isAdminAllChatsView || activeAdminConv) {
        return;
      }

      const name = nameInput.value.trim();
      let message = messageInput.value.trim();

      if (!activeDM && !isGlobalChat) {
        alert("Please select a chat first.");
        return;
      }

      if (!name || !message) {
        if (!message) messageInput.focus({ preventScroll: true });
        return;
      }

      const maxEmojis = getMaxEmojisPerMessage();
      if (countEmojisInMessage(message) > maxEmojis) {
        showEmojiLimitModal(maxEmojis);
        return;
      }

      // Capture who's actually still mentioned in the final text (Global
      // Chat only, and never while editing) — sent to send.php below as
      // mentioned_ids so it can persist + notify them server-side.
      const mentionsToNotify = (isGlobalChat && !editingMsgId)
        ? activeMentions.filter(function(m) { return message.indexOf('@' + m.name) !== -1; })
        : [];
      activeMentions = [];
      if (typeof messageInputHighlight !== 'undefined' && messageInputHighlight) {
        messageInputHighlight.textContent = '';
      }
      if (typeof closeMentionModal === 'function' && mentionModal && mentionModal.classList.contains('active')) {
        closeMentionModal();
      }

      // Capture the active reply (if any) as a real reply reference instead
      // of gluing fake "Replying to: ..." text onto the message body. Never
      // while editing an existing message — edit and reply are mutually
      // exclusive. This is what actually gets sent to the server as
      // reply_to= and persisted in messify_chat_messages.reply_to_msg_uuid.
      const activeReply = (replyState && !editingMsgId) ? replyState : null;
      hideReplyBanner();

      const wasViewingOlder = isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder);

      // Disable send button momentarily to prevent double-tap
      isSending = true;
      sendButton.classList.add('sending');
      sendButton.disabled = true;

      // Clear input immediately and reset textarea to single-line height.
      // Note: overflow-y is intentionally left alone here — it's controlled
      // entirely by CSS (overflow-y: scroll, scrollbar visually hidden via
      // scrollbar-width/::-webkit-scrollbar). Setting it inline to 'hidden'
      // used to permanently override that CSS rule after the first send,
      // silently breaking scroll on every long message typed afterward.
      resetMessageInputVisualState();
      messageInput.style.height = 'auto';

      // iOS: snap footer back to its default (single-line) position right away.
      // Double-rAF ensures the browser has reflowed the collapsed textarea before
      // we read its new offsetHeight — prevents the white-gap flash.
      if (isIOS && window.visualViewport) {
        requestAnimationFrame(function() {
          requestAnimationFrame(applyIOSViewport);
        });
      }

      // Keep keyboard open on mobile by immediately refocusing.
      // Suppress the blur→resetIOSViewport that fires when .focus() briefly
      // blurs the element — the keyboard never actually closes here.
      if (isIOS) iosBlurSuppressed = true;
      messageInput.focus({ preventScroll: true });
      if (isIOS) iosBlurSuppressed = false;

      // Show instant optimistic message bubble immediately in chatBox (only if NOT editing).
      let sendIndId = null;
      let sendUid = null;
      if (!editingMsgId) {
        const emptyChat = chatBox.querySelector('.empty-chat');
        if (emptyChat) emptyChat.remove();

        sendUid = ++sendingUidCounter;
        sendIndId = 'sending-indicator-' + sendUid;

        const d = new Date();
        const dateStr = d.toLocaleDateString('en-US', { timeZone: 'Asia/Manila', month: 'long', day: 'numeric', year: 'numeric' });
        const timeStr = d.toLocaleTimeString('en-US', { timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit', hour12: true });
        const fullTimeDisplay = `${dateStr} at ${timeStr}`;

        const emojiOnlyClass = isEmojiOnly(message) ? ' emoji-only' : '';
        const replyUuid = activeReply ? activeReply.msgId : null;
        const replyQuoteHtml = (() => {
          let snippetText = activeReply && activeReply.snippet ? activeReply.snippet : '';
          if (!snippetText && replyUuid) {
            const targetContainer = chatBox.querySelector(`.message-container[data-msg-id="${replyUuid}"]`);
            if (targetContainer && typeof getReplySnippet === 'function') {
              snippetText = getReplySnippet(targetContainer);
            }
          }
          if (!replyUuid || !snippetText) return '';
          if (String(snippetText).startsWith('image:')) {
            const imgFile = String(snippetText).slice(6);
            const cleanFile = imgFile.replace(/_thumb\.webp$/, '.webp');
            const thumbFile = cleanFile.replace(/\.webp$/, '_thumb.webp');
            const targetCont = chatBox ? chatBox.querySelector(`.message-container[data-msg-id="${replyUuid}"]`) : null;
            const targetImg = targetCont ? targetCont.querySelector('img.chat-viewable-image') : null;
            const imgSrc = (targetImg && targetImg.src) ? targetImg.src : ('uploads/' + encodeURIComponent(thumbFile));
            return `<div class="reply-quote reply-quote-image-container" data-reply-to="${escapeHtml(replyUuid)}" data-reply-file="${escapeHtml(cleanFile)}"><img src="${escapeHtml(imgSrc)}" class="reply-quote-image" alt="" referrerpolicy="no-referrer" draggable="false"></div>`;
          }
          return `<div class="reply-quote" data-reply-to="${escapeHtml(replyUuid)}"><div class="reply-quote-text">${escapeHtml(truncateForReply(snippetText, 120))}</div></div>`;
        })();

        const sendingBubble = document.createElement('div');
        sendingBubble.id = sendIndId;
        sendingBubble.setAttribute('data-sending-uid', String(sendUid));
        sendingBubble.setAttribute('data-created-at', d.toISOString());
        sendingBubble.setAttribute('data-created-time', String(Math.floor(Date.now() / 1000)));
        if (replyUuid) sendingBubble.setAttribute('data-reply-to', replyUuid);
        sendingBubble.className = 'message-container sent is-optimistic-sending msg-animate-sent';
        sendingBubble.innerHTML = `
          <div class="message-avatar" data-sender-name="${escapeHtml(name)}">${avatarInnerHtml(wsConfig.avatarUrl, getInitials(name))}</div>
          <div class="bubble-wrapper">
            <div class="message-click-timestamp">${fullTimeDisplay}</div>
            ${replyQuoteHtml}
            <div class="message-bubble${emojiOnlyClass}">
              <div class="message-content">${escapeHtml(message)}</div>
            </div>
          </div>
        `;
        const contentEl = sendingBubble.querySelector('.message-content');
        if (contentEl) {
          linkifyContent(contentEl);
          applyReadMoreToElement(contentEl);
        }
        const rqTextEl = sendingBubble.querySelector('.reply-quote-text');
        if (rqTextEl && typeof window.renderEmojiMartInElement === 'function') {
          window.renderEmojiMartInElement(rqTextEl);
        }
        sendingBubble.addEventListener('animationend', () => sendingBubble.classList.remove('msg-animate-sent'), { once: true });
        chatBox.appendChild(sendingBubble);
        window.replyJumpActive = false;
        shouldAutoScroll = true;
        userScrolledUp = false;
        if (typeof resetChatScrollTouchFlags === 'function') resetChatScrollTouchFlags(false);
        scrollToBottom(true, true, true);
        hideScrollIndicator(true);
      }

      const xhr = new XMLHttpRequest();
      let payload = '';

      if (editingMsgId) {
        const editedContainer = chatBox.querySelector(`.message-container[data-msg-id="${editingMsgId}"]`);
        if (editedContainer) {
          const currentEditCount = parseInt(editedContainer.getAttribute('data-edit-count') || '0', 10);
          if (currentEditCount >= 3) {
            showEditLimitModal();
            hideEditBanner();
            resetMessageInputVisualState();
            messageInput.style.height = 'auto';
            isSending = false;
            sendButton.classList.remove('sending');
            sendButton.disabled = false;
            return;
          }
          if (isMessageEditWindowExpired(editedContainer)) {
            showEditExpiredModal();
            hideEditBanner();
            resetMessageInputVisualState();
            messageInput.style.height = 'auto';
            isSending = false;
            sendButton.classList.remove('sending');
            sendButton.disabled = false;
            return;
          }
        }
        xhr.open('POST', 'edit_message.php', true);
        xhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        payload = 'msg_uuid=' + encodeURIComponent(editingMsgId) + '&message=' + encodeURIComponent(message);
      } else {
        // Route to correct send endpoint
        if (isGlobalChat) {
          xhr.open('POST', 'send.php', true);
        } else {
          xhr.open('POST', 'send_dm.php', true);
        }
        xhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        const replyToParam = activeReply ? '&reply_to=' + encodeURIComponent(activeReply.msgId) : '';
        // Sent inline with the message itself (instead of a separate
        // notify.php call after send.php responds) so the mention is
        // persisted + notified atomically with the message — see
        // GlobalChatManager::addTextMessage()/recordMentions().
        const mentionedIdsParam = mentionsToNotify.length
          ? '&mentioned_ids=' + encodeURIComponent(JSON.stringify(mentionsToNotify.map(function(m) { return m.account_id; })))
          : '';
        const targetConvId = (typeof getActiveChannelConvId === 'function')
          ? getActiveChannelConvId()
          : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
        const channelConvParam = isGlobalChat
          ? '&conv_id=' + encodeURIComponent(targetConvId)
          : '';
        payload = isGlobalChat
          ? 'message=' + encodeURIComponent(message) + replyToParam + mentionedIdsParam + channelConvParam
          : 'target_id=' + encodeURIComponent(activeDMAccountId || 0) + '&target_user=' + encodeURIComponent(activeDM) + '&message=' + encodeURIComponent(message) + replyToParam;
      }

      // Fire the XHR immediately — no artificial delay. The "Sending..." bubble
      // animation above already gives instant visual feedback that the send
      // was registered, so re-enable send controls right after dispatching.
      // Invalidate cache for active DM when sending a message so next load is fresh
      if (typeof dmMessageCache !== 'undefined') {
        if (activeDM) dmMessageCache.delete(activeDM);
        if (activeDMAccountId) {
          dmMessageCache.delete('id_' + activeDMAccountId);
          dmMessageCache.delete(String(activeDMAccountId));
        }
      }

      try { xhr.send(payload); } catch (e) { /* ignore send errors here */ }
      isSending = false;
      sendButton.classList.remove('sending');
      sendButton.disabled = false;

      xhr.onload = function () {
        if (this.status === 200) {
          // NOTE: mentioned users are notified server-side now — see
          // mentioned_ids in the payload above and
          // GlobalChatManager::addTextMessage()/recordMentions(). No
          // separate notify.php call needed here anymore.

          // Stop typing indicator immediately on successful send
          if (localTypingTimeout) {
            clearTimeout(localTypingTimeout);
            localTypingTimeout = null;
          }
          if (localTypingHeartbeat) {
            clearInterval(localTypingHeartbeat);
            localTypingHeartbeat = null;
          }
          if (localIsTyping) {
            localIsTyping = false;
            sendTypingStatus(false);
          }

          let resData = null;
          try { resData = JSON.parse(this.responseText); } catch(e) {}
          const confirmedMsg = (resData && resData.message) ? resData.message : null;

          // Optimistically patch the edited bubble in-place so it updates
          // instantly without waiting for loadChatForced() to re-render.
          let capturedEditingMsgId = null;
          let newEditCount = 1;
          if (editingMsgId) {
            capturedEditingMsgId = editingMsgId;
            const editedContainer = chatBox.querySelector(
              `.message-container[data-msg-id="${editingMsgId}"]`
            );
            if (editedContainer) {
              const prevEditCount = parseInt(editedContainer.getAttribute('data-edit-count') || '0', 10);
              newEditCount = (resData && typeof resData.edit_count !== 'undefined') ? Number(resData.edit_count) : (prevEditCount + 1);
              editedContainer.setAttribute('data-edit-count', String(newEditCount));

              const editedBubble = editedContainer.querySelector('.message-bubble');
              const contentEl = editedContainer.querySelector('.message-bubble .message-content');
              if (contentEl) {
                contentEl.textContent = message;
                delete contentEl.dataset.linkified;
                linkifyContent(contentEl);
                reapplyReadMore(contentEl);
              }
              // Re-evaluate emoji-only styling since editing can change whether
              // the message is now (or is no longer) emoji-only.
              if (editedBubble) {
                editedBubble.classList.toggle('emoji-only', isEmojiOnly(message));
              }

              // Inject "edited" label if not already present
              const bubbleWrapper = editedContainer.querySelector('.bubble-wrapper');
              if (bubbleWrapper && !bubbleWrapper.querySelector('.message-edited-label')) {
                const label = document.createElement('div');
                label.className = 'message-edited-label';
                label.style.cssText = 'font-size:10px;color:var(--text-secondary);opacity:0.8;margin-bottom:2px;font-style:italic;';
                label.textContent = 'edited';
                bubbleWrapper.insertBefore(label, bubbleWrapper.firstChild);
              }
            }

            // Real-time reply reflection: update any reply bubbles referencing this message
            if (typeof updateRepliesForEditedMessage === 'function') {
              updateRepliesForEditedMessage(capturedEditingMsgId, message);
            }

            // If current user is replying to this message, update banner preview
            if (typeof replyState !== 'undefined' && replyState && replyState.msgId === capturedEditingMsgId) {
              replyState.snippet = message;
              if (typeof showReplyBanner === 'function') {
                showReplyBanner(message);
              }
            }

            if (typeof dmMessageCache !== 'undefined') {
              dmMessageCache.clear();
            }

            hideEditBanner();
            if (typeof syncActiveChatCacheFromDom === 'function') syncActiveChatCacheFromDom();
          }

          // Confirm optimistic message in-place without full chat reload.
          // If the user was viewing older history (e.g. jumped to a distant reply),
          // returning to latest chat resets the view and snaps cleanly to the live bottom.
          if (!editingMsgId && sendIndId) {
            if (wasViewingOlder) {
              if (typeof clearSendingOverlay === 'function') clearSendingOverlay();
              const ind = document.getElementById(sendIndId) || chatBox.querySelector(`[data-sending-uid="${sendUid}"]`);
              if (ind && ind.parentNode) ind.parentNode.removeChild(ind);
              returnToLatestChat();
            } else {
              const sendingBubble = document.getElementById(sendIndId) || chatBox.querySelector(`[data-sending-uid="${sendUid}"]`);
              if (sendingBubble) {
                if (confirmedMsg && confirmedMsg.id) {
                  const existingInChatBox = chatBox.querySelector(`.message-container[data-msg-id="${confirmedMsg.id}"]`);
                  if (existingInChatBox && existingInChatBox !== sendingBubble) {
                    if (sendingBubble.parentNode) sendingBubble.parentNode.removeChild(sendingBubble);
                    updateSeenIndicator();
                    if (!userScrolledUp && !wasViewingOlder) {
                      scrollToBottom(true, true, true);
                    }
                    if (typeof syncActiveChatCacheFromDom === 'function') syncActiveChatCacheFromDom();
                  } else {
                    sendingBubble.setAttribute('data-msg-id', confirmedMsg.id);
                    sendingBubble.setAttribute('data-created-at', confirmedMsg.created_at || new Date().toISOString());
                    sendingBubble.setAttribute('data-created-time', String(Math.floor(Date.now() / 1000)));
                    sendingBubble.setAttribute('data-edit-count', '0');
                    const replyUuid = (confirmedMsg && confirmedMsg.reply_to_msg_uuid) ? confirmedMsg.reply_to_msg_uuid : (activeReply ? activeReply.msgId : null);
                    if (replyUuid) {
                      sendingBubble.setAttribute('data-reply-to', replyUuid);
                    }
                    sendingBubble.removeAttribute('id');
                    sendingBubble.removeAttribute('data-sending-uid');
                    sendingBubble.classList.remove('is-optimistic-sending');

                    const serverContent = confirmedMsg.plaintext;
                    if (serverContent && serverContent !== message) {
                      const contentEl = sendingBubble.querySelector('.message-content');
                      if (contentEl) {
                        contentEl.textContent = serverContent;
                        linkifyContent(contentEl);
                        applyReadMoreToElement(contentEl);
                      }
                    }

                    applyAdminBadges();
                    if (!gcViewingOlder && !dmViewingOlder) {
                      const trimmed = trimChatMessages(MAX_WINDOW);
                      if (trimmed) refreshCursorAfterTopTrim();
                    }
                    updateSeenIndicator();
                    if (!userScrolledUp && !wasViewingOlder) {
                      scrollToBottom(true, true, true);
                    }
                    if (typeof syncActiveChatCacheFromDom === 'function') syncActiveChatCacheFromDom();
                  }
                } else {
                  // If confirmedMsg is missing or invalid, remove optimistic bubble
                  if (sendingBubble.parentNode) sendingBubble.parentNode.removeChild(sendingBubble);
                }
              }
            }
          }

          // Broadcast notification via WebSocket so other clients patch DOM.
          if (ws && ws.readyState === WebSocket.OPEN) {
            const wasEditing = !!capturedEditingMsgId;
            const targetConvId = (typeof getActiveChannelConvId === 'function')
              ? getActiveChannelConvId()
              : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
            const isOffice = isGlobalChat && Boolean(targetConvId && targetConvId.startsWith('office_'));
            const isCustomGc = isGlobalChat && Boolean(targetConvId && targetConvId.startsWith('gc_'));
            const effectiveChatType = isGlobalChat ? (isCustomGc ? 'custom_gc' : (isOffice ? 'office_gc' : 'global')) : 'private';

            if (wasEditing) {
              ws.send(JSON.stringify({
                type: 'message_edited',
                msg_uuid: capturedEditingMsgId,
                message: message,
                edit_count: newEditCount,
                chat_type: effectiveChatType,
                conv_id: isGlobalChat ? targetConvId : null,
                recipient_id: activeDMAccountId || null
              }));
            } else if (!confirmedMsg || !confirmedMsg.id) {
              const mentionedIds = (typeof activeMentions !== 'undefined' && Array.isArray(activeMentions))
                ? activeMentions.map(m => m.account_id)
                : [];
              const replyToUuid = (confirmedMsg && confirmedMsg.reply_to_msg_uuid)
                ? confirmedMsg.reply_to_msg_uuid
                : (activeReply ? activeReply.msgId : null);
              const replySnippet = activeReply ? activeReply.snippet : null;
              ws.send(JSON.stringify({
                type: 'message',
                chat_type: effectiveChatType,
                conv_id: isGlobalChat ? targetConvId : null,
                recipient_id: activeDMAccountId || null,
                msg_uuid: (confirmedMsg && confirmedMsg.id) ? confirmedMsg.id : null,
                message: message,
                mentioned_ids: mentionedIds,
                reply_to_msg_uuid: replyToUuid,
                reply_snippet: replySnippet,
                created_at: new Date().toISOString()
              }));
            }
          }

          // Fallback only if confirmedMsg missing (optimistic bubble already converted above)
          if (!confirmedMsg) {
            if (typeof clearSendingOverlay === 'function') clearSendingOverlay();
            if (wasViewingOlder) {
              returnToLatestChat();
            } else {
              window.replyJumpActive = false;
              userScrolledUp = false;
              shouldAutoScroll = true;
              if (typeof resetChatScrollTouchFlags === 'function') resetChatScrollTouchFlags(false);
              scrollToBottom(true, true, true);
              hideScrollIndicator(true);
              if (isGlobalChat) { isLoadingGC = false; loadGlobalChat(false); }
              else loadChatForced();
            }
          }

          // Bump the conversation to the top of the sidebar after a successful send.
          // No fetch needed — we just move the user row up in-place.
          if (isGlobalChat) {
            const targetConvId = (typeof getActiveChannelConvId === 'function')
              ? getActiveChannelConvId()
              : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
            if (targetConvId && (targetConvId.startsWith('gc_') || targetConvId.startsWith('office_'))) {
              bumpSidebarUser(targetConvId, { lastMessage: message });
            }
          } else if (activeDM) {
            if (!bumpSidebarUser(activeDM, { lastMessage: message })) {
              fetchUsers();
            }
          }
        } else {
          // Server error — remove only THIS send's optimistic bubble
          if (sendIndId) {
            const indicator = document.getElementById(sendIndId);
            if (indicator) indicator.remove();
          }
          if (editingMsgId) {
            let resData = null;
            try { resData = JSON.parse(this.responseText); } catch(e) {}
            const errMsg = (resData && resData.error) ? resData.error : 'Failed to update message.';
            if (errMsg.toLowerCase().includes('2 minutes')) {
              showEditExpiredModal(errMsg);
            } else if (errMsg.toLowerCase().includes('3 times') || errMsg.toLowerCase().includes('edited up to')) {
              showEditLimitModal(errMsg);
            } else if (typeof showGeneralToast === 'function') {
              showGeneralToast(errMsg, true);
            }
            hideEditBanner();
            resetMessageInputVisualState();
            messageInput.style.height = 'auto';
          }
        }
      };

      xhr.onerror = function() {
        const indicator = document.getElementById(sendIndId);
        if (indicator) indicator.remove();
        if (editingMsgId) {
          if (typeof showGeneralToast === 'function') {
            showGeneralToast('Failed to update message due to network error.', true);
          }
          hideEditBanner();
          resetMessageInputVisualState();
          messageInput.style.height = 'auto';
        }
      };
    });

    // Prevent send button from stealing focus (keeps keyboard open on mobile)
    sendButton.addEventListener('mousedown', function(e) {
      e.preventDefault();
    });

    // Mobile: use touchend (not touchstart) to avoid double-fire with the
    // browser's synthetic click event. bubbles:true ensures the form listener catches it.
    let touchFired = false;
    sendButton.addEventListener('touchend', function(e) {
      e.preventDefault(); // block the synthetic mouse click that follows
      if (touchFired) return;
      touchFired = true;
      document.getElementById('chatForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
      setTimeout(() => { touchFired = false; }, 500);
    }, {passive: false});

    // Super Admin command visual indicator: while typing exactly "/clear"
    // (case-insensitive), color the whole input red so it's clear it will be
    // treated as a command. Purely cosmetic — has no bearing on whether the
    // command actually executes (that's still gated by isAdmin above and by
    // server-side Auth::isAdmin() checks on every endpoint).
    if (messageInput) {
      messageInput.addEventListener('input', function() {
        const cmd = this.value.trim().toLowerCase();
        const canClearHere = (typeof isAdmin !== 'undefined' && isAdmin) || (isGlobalChat && window.activeChannel === 'office' && window.currentOfficeInfo && !!window.currentOfficeInfo.is_gc_admin);
        if ((canClearHere && cmd === '/clear') || ((typeof isAdmin !== 'undefined' && isAdmin) && cmd === '/backup')) {
          this.style.color = '#e74c3c';
        } else {
          this.style.color = '';
        }
      });
    }

    let lastInputLength = 0;
    function autoResizeMessageInput() {
      if (!messageInput) return;
      const val = messageInput.value || '';
      if (!val.trim()) {
        lastInputLength = 0;
        if (messageInput.style.height !== '40px') {
          messageInput.style.height = '40px';
        }
        return;
      }

      const currentHeight = messageInput.offsetHeight || 40;
      if (val.length >= lastInputLength) {
        if (messageInput.scrollHeight > currentHeight && currentHeight < 120) {
          const newHeight = Math.min(Math.max(messageInput.scrollHeight, 40), 120);
          messageInput.style.height = newHeight + 'px';
        }
      } else {
        const prevST = chatBox ? chatBox.scrollTop : null;
        messageInput.style.height = 'auto';
        const newHeight = Math.min(Math.max(messageInput.scrollHeight, 40), 120);
        messageInput.style.height = newHeight + 'px';
        if (chatBox && prevST !== null && Math.abs(chatBox.scrollTop - prevST) > 1) {
          chatBox.scrollTop = prevST;
        }
      }
      lastInputLength = val.length;
    }

    // On a fresh (uncached) page load, the 'Inter' webfont swaps in a beat
    // after the fallback font first paints (font-display: swap). If that
    // swap lands while the user is mid-keystroke, the fallback→Inter metric
    // change makes scrollHeight jump, and the textarea visibly resizes on
    // its own. Re-run the resize the moment the font is actually ready so
    // the box snaps to its final size proactively instead of jittering
    // under the user's typing. Only refreshed pages (font already cached)
    // skip this entirely since fonts.ready resolves before first paint.
    autoResizeMessageInput(); // set the correct initial height right away, in
                               // sync with box-sizing:border-box, instead of
                               // relying on the CSS min-height to "just match"
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () {
        autoResizeMessageInput();
      });
    }

    messageInput.addEventListener('input', function() {
      autoResizeMessageInput();
      // Keep overflow-y:scroll always (scrollbar hidden via CSS, not JS toggle)

      // Typing indicator: only fire for private DMs (not global, not admin spy)
      if (activeDM && activeDMAccountId && !isGlobalChat && !activeAdminConv) {
        if (!localIsTyping) {
          localIsTyping = true;
          sendTypingStatus(true);
          // Heartbeat: keep re-sending "true" every 2s while user keeps typing,
          // so the receiver's 4s auto-expire timer keeps getting refreshed.
          if (localTypingHeartbeat) clearInterval(localTypingHeartbeat);
          localTypingHeartbeat = setInterval(function() {
            if (localIsTyping) {
              sendTypingStatus(true);
            }
          }, 2000);
        }
        // Restart the idle timeout – if user stops typing for 3s, cancel indicator
        if (localTypingTimeout) clearTimeout(localTypingTimeout);
        localTypingTimeout = setTimeout(function() {
          localIsTyping = false;
          localTypingTimeout = null;
          if (localTypingHeartbeat) {
            clearInterval(localTypingHeartbeat);
            localTypingHeartbeat = null;
          }
          sendTypingStatus(false);
        }, 3000);
      }

      // Real-Time Typing Preview Keystroke Dispatch (300ms debounced)
      handleChatInputKeystroke();
    });

    // ── Real-Time Typing Preview & Communication Settings ────────────────
    const clientActivePreviews = new Map(); // senderId -> { preview }
    window.clientActivePreviews = clientActivePreviews;
    let typingPreviewDebounceTimer = null;

    function isCommSettingEnabled(val) {
      return val !== false && val !== 'f' && val !== 'false' && val !== 0 && val !== '0' && val !== 'off' && val !== 'no';
    }
    window.isCommSettingEnabled = isCommSettingEnabled;

    function sendTypingPreview() {
      if (!activeDM || !activeDMAccountId || isGlobalChat || activeAdminConv) return;
      if (!ws || ws.readyState !== WebSocket.OPEN) return;

      const textInput = document.getElementById('messageInput');
      if (!textInput) return;

      const rawText = textInput.value || '';
      let cleanText = rawText.substring(0, 1000);
      const lowerText = cleanText.trim().toLowerCase();

      // For admin users only: suppress specifically /clear and /backup (and their exact spelling prefixes like /c, /cl, /b, /ba)
      const isUserAdmin = (typeof isAdmin !== 'undefined' && isAdmin) || (typeof serverIsAdmin !== 'undefined' && serverIsAdmin);
      if (isUserAdmin && lowerText.length >= 2) {
        if ('/clear'.startsWith(lowerText) || '/backup'.startsWith(lowerText)) {
          cleanText = '';
        }
      }

      // Default to true when settings object is missing (e.g. DB unavailable on load)
      const _senderAllowTyping = window.currentUserCommSettings
        ? isCommSettingEnabled(window.currentUserCommSettings.allow_typing_preview)
        : true;
      const _senderAllowSee = window.currentUserCommSettings
        ? isCommSettingEnabled(window.currentUserCommSettings.allow_see_typing_preview)
        : true;

      if (!_senderAllowTyping) {
        cleanText = '';
      }

      const payload = {
        type: 'typing_preview',
        recipient_id: activeDMAccountId,
        preview: cleanText,
        allow_typing_preview: _senderAllowTyping,
        allow_see_typing_preview: _senderAllowSee
      };

      ws.send(JSON.stringify(payload));
    }

    function handleChatInputKeystroke() {
      // Send immediately over WebSocket with ZERO DELAY for instant keystroke preview
      sendTypingPreview();
    }

    function handleIncomingTypingPreview(data) {
      const senderId = Number(data.sender_id);
      if (!senderId || senderId === wsConfig.accountId) return;

      // Only block if explicitly set to false; missing settings defaults to ON
      const allowSeePreview = window.currentUserCommSettings
        ? isCommSettingEnabled(window.currentUserCommSettings.allow_see_typing_preview)
        : true;
      if (!allowSeePreview) {
        clientActivePreviews.delete(senderId);
        updateSidebarPreviewState(senderId, null);
        return;
      }

      const previewText = (data.preview || '').trim();

      if (!previewText) {
        clientActivePreviews.delete(senderId);
        updateSidebarPreviewState(senderId, null);
      } else {
        clientActivePreviews.set(senderId, {
          preview: previewText,
          isSent: false
        });

        const isChatOpenWithSender = (activeDM && activeDMAccountId === senderId);
        if (isChatOpenWithSender) {
          // Use sender_name from the WS payload as a reliable fallback so the
          // typing indicator never shows "User N" when allUsersData hasn't
          // loaded yet or doesn't contain the sender.
          const senderUser = allUsersData.find(u => Number(u.account_id) === senderId);
          const senderName = (senderUser && senderUser.full_name)
            ? senderUser.full_name
            : (data.sender_name || `User ${senderId}`);
          showTypingIndicator(senderName, true);
        }
        updateSidebarPreviewState(senderId, previewText);
      }
    }

    function handleIncomingTypingPreviewCleared(data) {
      const senderId = Number(data.sender_id);
      if (!senderId) return;

      clientActivePreviews.delete(senderId);
      updateSidebarPreviewState(senderId, null);
      if (activeDM && Number(activeDMAccountId) === senderId && typeof showTypingIndicator === 'function') {
        showTypingIndicator('', false);
      }
    }

    function handleIncomingTypingPreviewSent(data) {
      const senderId = Number(data.sender_id);
      if (!senderId) return;

      clientActivePreviews.set(senderId, {
        preview: '',
        isSent: true
      });
      updateSidebarPreviewState(senderId, null);
      if (activeDM && Number(activeDMAccountId) === senderId && typeof showTypingIndicator === 'function') {
        showTypingIndicator('', false);
      }
    }

    // Shows/hides the live chat text preview under the user name in the header.
    // This is the real-time text the other user is constructing before sending.
    function updateHeaderTypingPreview(senderId, previewText) {
      const previewEl = document.getElementById('headerTypingPreview');
      if (!previewEl) return;

      const isChatOpenWithSender = (activeDM && activeDMAccountId === Number(senderId));
      if (!isChatOpenWithSender) return;

      if (previewText) {
        // Cap at 50 chars so the header doesn't overflow with very long lines
        const MAX_PREVIEW = 50;
        const display = previewText.length > MAX_PREVIEW
          ? previewText.slice(0, MAX_PREVIEW) + '...'
          : previewText;
        previewEl.textContent = display;
        if (typeof window.renderEmojiMartInElement === 'function') {
          delete previewEl.dataset.emRendered;
          window.renderEmojiMartInElement(previewEl);
        }
        previewEl.classList.add('active');
      } else {
        previewEl.textContent = '';
        previewEl.classList.remove('active');
      }
    }

    function updateSidebarPreviewState(senderId, previewText) {
      const sId = Number(senderId);
      if (!sId) return;
      const user = (allUsersData || []).find(u => Number(u.account_id) === sId);
      const itemKey = (user && typeof getUserItemKey === 'function')
        ? getUserItemKey(user)
        : ('user_' + String(sId));
      const rowItem = (typeof sidebarUserItems !== 'undefined' && (
          sidebarUserItems.get(itemKey) ||
          sidebarUserItems.get('user_' + String(sId)) ||
          (user && user.username ? sidebarUserItems.get(user.username) : null)
        )) || document.querySelector(`#sidebarUsers .user-item[data-account-id="${sId}"]`);
      if (!rowItem) return;

      const infoEl = rowItem._info || rowItem.querySelector('.user-info');
      if (infoEl) {
        let lastMsgEl = infoEl.querySelector('.user-last-msg');
        if (!lastMsgEl) {
          lastMsgEl = document.createElement('div');
          lastMsgEl.className = 'user-last-msg';
          infoEl.appendChild(lastMsgEl);
        }

        if (previewText !== null && previewText !== '') {
          lastMsgEl.textContent = previewText;
          if (typeof window.renderEmojiMartInElement === 'function') {
            delete lastMsgEl.dataset.emRendered;
            window.renderEmojiMartInElement(lastMsgEl);
          }
          lastMsgEl.style.display = 'block';
          lastMsgEl.style.fontStyle = 'italic';
          lastMsgEl.style.color = 'var(--primary-color, #1b74e4)';
        } else {
          lastMsgEl.textContent = '';
          lastMsgEl.style.fontStyle = '';
          lastMsgEl.style.color = '';
          lastMsgEl.style.display = 'block';
        }
      }
    }
    window.updateSidebarPreviewState = updateSidebarPreviewState;

    // Immediately apply a comm setting change: update memory, broadcast via WS,
    // and persist to DB in the background (fire-and-forget).
    function applyCommSettingsChange(settings) {
      const merged = Object.assign({}, window.currentUserCommSettings || {}, settings);
      merged.allow_typing_preview = isCommSettingEnabled(merged.allow_typing_preview);
      merged.allow_see_typing_preview = isCommSettingEnabled(merged.allow_see_typing_preview);
      window.currentUserCommSettings = merged;

      if (!merged.allow_see_typing_preview) {
        Array.from(clientActivePreviews.keys()).forEach((sid) => {
          updateSidebarPreviewState(sid, null);
        });
        clientActivePreviews.clear();
      }
      if (!merged.allow_typing_preview) {
        sendTypingPreview();
      }

      if (ws && ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify({
          type: 'update_comm_settings',
          account_id: wsConfig.accountId,
          ...merged
        }));
      }
      // Persist in background — failures are non-fatal; in-memory + WS state is already correct
      fetch('save_comm_settings.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(merged)
      }).catch(() => {});
    }

    window.openCommSettingsModal = function() {
      const modal = document.getElementById('commSettingsModal');
      if (!modal) return;
      
      const chk1 = document.getElementById('chkAllowTypingPreview');
      const chk2 = document.getElementById('chkAllowSeeTypingPreview');

      const s = window.currentUserCommSettings || {};
      if (chk1) chk1.checked = isCommSettingEnabled(s.allow_typing_preview);
      if (chk2) chk2.checked = isCommSettingEnabled(s.allow_see_typing_preview);

      // Live toggle: apply change immediately on every checkbox click
      if (chk1 && !chk1._commListener) {
        chk1._commListener = true;
        chk1.addEventListener('change', () => {
          applyCommSettingsChange({ allow_typing_preview: chk1.checked });
        });
      }
      if (chk2 && !chk2._commListener) {
        chk2._commListener = true;
        chk2.addEventListener('change', () => {
          applyCommSettingsChange({ allow_see_typing_preview: chk2.checked });
        });
      }

      if (typeof syncDarkModeUI === 'function') {
        syncDarkModeUI();
      }

      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
    };

    window.closeCommSettingsModal = function() {
      const modal = document.getElementById('commSettingsModal');
      if (modal) {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
      }
    };

    window.saveCommSettings = function() {
      // Settings are already applied in real-time via checkbox change listeners.
      // "Save Settings" just closes the modal.
      closeCommSettingsModal();
    };

    // Attach click listener directly to settings button
    const commBtn = document.getElementById('commSettingsBtn');
    if (commBtn) {
      commBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        openCommSettingsModal();
      });
    }

    // ── User Verification Modal (Super Admin only) ──────────────────────────────
    let _verifySearchTimer = null;

    window.openUserVerificationModal = function() {
      closeCommSettingsModal();
      const modal = document.getElementById('userVerificationModal');
      if (!modal) return;
      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      const input = document.getElementById('verifySearchInput');
      if (input) {
        input.value = '';
        setTimeout(() => input.focus(), 80);
      }
      document.getElementById('verifySearchResults').innerHTML = '';
    };

    window.closeUserVerificationModal = function() {
      const modal = document.getElementById('userVerificationModal');
      if (modal) {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
      }
    };

    // Search on input with 400ms debounce — no fetch-all
    const verifyInput = document.getElementById('verifySearchInput');
    if (verifyInput) {
      verifyInput.addEventListener('input', function() {
        clearTimeout(_verifySearchTimer);
        const q = this.value.trim();
        const resultsEl = document.getElementById('verifySearchResults');
        if (q === '') {
          resultsEl.innerHTML = '';
          return;
        }
        _verifySearchTimer = setTimeout(() => {
          resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:8px 0;">Searching…</div>';
          fetch('search_users_verify.php?q=' + encodeURIComponent(q) + '&_t=' + Date.now(), { cache: 'no-store' })
            .then(r => r.json())
            .then(data => {
              const users = (data.users || []).slice(0, 1);
              if (users.length === 0) {
                resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:8px 0;">No users found.</div>';
                return;
              }
              resultsEl.innerHTML = '';
              users.forEach(u => {
                const targetId = Number(u.account_id);
                const isVerified = Boolean(u.is_messify_verified === true || u.is_messify_verified === 1 || u.is_messify_verified === '1' || u.is_messify_verified === 't');
                u.is_messify_verified = isVerified;

                // Keep local state synchronized with authoritative DB state
                if (!Number.isNaN(targetId) && targetId > 0 && typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds) {
                  if (isVerified) {
                    verifiedAccountIds.add(targetId);
                  } else {
                    verifiedAccountIds.delete(targetId);
                  }
                  window.verifiedAccountIds = Array.from(verifiedAccountIds);
                }
                if (typeof allUsersData !== 'undefined' && Array.isArray(allUsersData)) {
                  const foundUser = allUsersData.find(usr => !usr.is_office_gc && !usr.is_custom_gc && Number(usr.account_id) === targetId);
                  if (foundUser) foundUser.is_messify_verified = isVerified;
                }
                if (typeof renderSidebarUsers === 'function') renderSidebarUsers();
                if (typeof applyHeaderAdminBadge === 'function') applyHeaderAdminBadge();
                if (typeof applyAdminBadges === 'function') applyAdminBadges();

                const row = document.createElement('div');
                row.dataset.accountId = u.account_id;
                row.setAttribute('data-account-id', u.account_id);
                row.style.cssText = 'display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--border-color);border-radius:8px;background:var(--bg-secondary);';

                // Name + badge
                const nameSpan = document.createElement('span');
                nameSpan.className = 'verify-name-span';
                nameSpan.style.cssText = 'flex:1;min-width:0;font-size:14px;font-weight:600;color:var(--text-primary);display:flex;align-items:center;gap:6px;';

                const nameTextSpan = document.createElement('span');
                nameTextSpan.className = 'verify-name-text';
                nameTextSpan.style.cssText = 'flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
                nameTextSpan.textContent = u.full_name;
                nameTextSpan.title = u.full_name;
                nameSpan.appendChild(nameTextSpan);

                if (isVerified) {
                  const b = document.createElement('span');
                  b.className = 'verified-badge';
                  b.style.cssText = 'flex-shrink:0;';
                  b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
                  nameSpan.appendChild(b);
                }

                // Toggle switch
                const label = document.createElement('label');
                label.style.cssText = 'position:relative;display:inline-block;width:40px;height:22px;flex-shrink:0;cursor:pointer;';
                const chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.checked = isVerified;
                chk.style.cssText = 'opacity:0;width:0;height:0;position:absolute;';
                const slider = document.createElement('span');
                slider.className = 'slider-bg';
                slider.style.cssText = `position:absolute;inset:0;border-radius:22px;transition:background 0.2s;background:${chk.checked ? '#1b74e4' : 'var(--border-color)'};`;
                const knob = document.createElement('span');
                knob.className = 'slider-knob';
                knob.style.cssText = `position:absolute;top:3px;left:${chk.checked ? '21px' : '3px'};width:16px;height:16px;border-radius:50%;background:#fff;transition:left 0.2s,background 0.2s;box-shadow:0 1px 3px rgba(0,0,0,0.3);`;
                slider.appendChild(knob);
                label.appendChild(chk);
                label.appendChild(slider);

                chk.addEventListener('change', function() {
                  const newVal = this.checked;
                  const targetId = Number(u.account_id);
                  slider.style.background = newVal ? '#1b74e4' : 'var(--border-color)';
                  knob.style.left = newVal ? '21px' : '3px';
                  // Add or remove badge from the name in the result row
                  const existingBadge = nameSpan.querySelector('.verified-badge');
                  if (newVal && !existingBadge) {
                    const b = document.createElement('span');
                    b.className = 'verified-badge';
                    b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
                    nameSpan.appendChild(b);
                  } else if (!newVal && existingBadge) {
                    existingBadge.remove();
                  }

                  // Instantly update local state on this client
                  if (typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds && verifiedAccountIds.add) {
                    if (newVal) {
                      verifiedAccountIds.add(targetId);
                    } else {
                      verifiedAccountIds.delete(targetId);
                    }
                  }
                  if (Array.isArray(window.verifiedAccountIds)) {
                    if (newVal && !window.verifiedAccountIds.includes(targetId)) {
                      window.verifiedAccountIds.push(targetId);
                    } else if (!newVal) {
                      window.verifiedAccountIds = window.verifiedAccountIds.filter(id => Number(id) !== targetId);
                    }
                  }
                  if (Array.isArray(allUsersData)) {
                    const userObj = allUsersData.find(x => Number(x.account_id) === targetId);
                    if (userObj) {
                      userObj.is_messify_verified = newVal;
                    }
                  }
                  if (typeof renderSidebarUsers === 'function') {
                    renderSidebarUsers();
                  }
                  if (Number(activeDMAccountId) === targetId && typeof applyHeaderAdminBadge === 'function') {
                    applyHeaderAdminBadge();
                  }
                  if (typeof applyAdminBadges === 'function') {
                    applyAdminBadges();
                  }
                  if (typeof window.syncOfficeMembersModalVerification === 'function') {
                    window.syncOfficeMembersModalVerification(targetId, newVal);
                  }

                  // Persist via backend (WS broadcast is handled server-side)
                  fetch('set_verification.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ account_id: targetId, is_verified: newVal })
                  }).then(r => r.json()).then(res => {
                    if (!res.ok) {
                      // Revert toggle on failure
                      chk.checked = !newVal;
                      slider.style.background = !newVal ? '#1b74e4' : 'var(--border-color)';
                      knob.style.left = !newVal ? '21px' : '3px';
                      const revertBadge = nameSpan.querySelector('.verified-badge');
                      if (!newVal && !revertBadge) {
                        const b = document.createElement('span');
                        b.className = 'verified-badge';
                        b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
                        nameSpan.appendChild(b);
                      } else if (newVal && revertBadge) {
                        revertBadge.remove();
                      }
                      if (typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds && verifiedAccountIds.add) {
                        if (!newVal) {
                          verifiedAccountIds.add(targetId);
                        } else {
                          verifiedAccountIds.delete(targetId);
                        }
                      }
                      if (Array.isArray(window.verifiedAccountIds)) {
                        if (!newVal && !window.verifiedAccountIds.includes(targetId)) {
                          window.verifiedAccountIds.push(targetId);
                        } else if (newVal) {
                          window.verifiedAccountIds = window.verifiedAccountIds.filter(id => Number(id) !== targetId);
                        }
                      }
                      if (Array.isArray(allUsersData)) {
                        const userObj = allUsersData.find(x => Number(x.account_id) === targetId);
                        if (userObj) {
                          userObj.is_messify_verified = !newVal;
                        }
                      }
                      if (typeof renderSidebarUsers === 'function') renderSidebarUsers();
                      if (Number(activeDMAccountId) === targetId && typeof applyHeaderAdminBadge === 'function') applyHeaderAdminBadge();
                      if (typeof applyAdminBadges === 'function') applyAdminBadges();
                      if (typeof window.syncOfficeMembersModalVerification === 'function') {
                        window.syncOfficeMembersModalVerification(targetId, !newVal);
                      }
                    }
                  }).catch(() => {
                    chk.checked = !newVal;
                    slider.style.background = !newVal ? '#1b74e4' : 'var(--border-color)';
                    knob.style.left = !newVal ? '21px' : '3px';
                    const revertBadge = nameSpan.querySelector('.verified-badge');
                    if (!newVal && !revertBadge) {
                      const b = document.createElement('span');
                      b.className = 'verified-badge';
                      b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
                      nameSpan.appendChild(b);
                    } else if (newVal && revertBadge) {
                      revertBadge.remove();
                    }
                    if (typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds && verifiedAccountIds.add) {
                      if (!newVal) {
                        verifiedAccountIds.add(targetId);
                      } else {
                        verifiedAccountIds.delete(targetId);
                      }
                    }
                    if (Array.isArray(window.verifiedAccountIds)) {
                      if (!newVal && !window.verifiedAccountIds.includes(targetId)) {
                        window.verifiedAccountIds.push(targetId);
                      } else if (newVal) {
                        window.verifiedAccountIds = window.verifiedAccountIds.filter(id => Number(id) !== targetId);
                      }
                    }
                    if (Array.isArray(allUsersData)) {
                      const userObj = allUsersData.find(x => Number(x.account_id) === targetId);
                      if (userObj) {
                        userObj.is_messify_verified = !newVal;
                      }
                    }
                    if (typeof renderSidebarUsers === 'function') renderSidebarUsers();
                    if (Number(activeDMAccountId) === targetId && typeof applyHeaderAdminBadge === 'function') applyHeaderAdminBadge();
                    if (typeof applyAdminBadges === 'function') applyAdminBadges();
                    if (typeof window.syncOfficeMembersModalVerification === 'function') {
                      window.syncOfficeMembersModalVerification(targetId, !newVal);
                    }
                  });
                });

                row.appendChild(nameSpan);
                row.appendChild(label);
                resultsEl.appendChild(row);
              });
            })
            .catch(() => {
              resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:8px 0;">Search failed. Please try again.</div>';
            });
        }, 400);
      });
    }

    window._syncVerifyModalRow = function(accountId, isVerified) {
      const row = document.querySelector(`#verifySearchResults [data-account-id="${accountId}"]`) ||
        Array.from(document.querySelectorAll('#verifySearchResults > div')).find(el => Number(el.dataset?.accountId || el.getAttribute?.('data-account-id')) === Number(accountId));
      if (!row) return;

      const chk = row.querySelector('input[type="checkbox"]');
      if (chk && chk.checked !== isVerified) {
        chk.checked = isVerified;
        
        // update slider and knob
        const slider = row.querySelector('.slider-bg');
        const knob = row.querySelector('.slider-knob');
        if (slider) slider.style.background = isVerified ? '#1b74e4' : 'var(--border-color)';
        if (knob) knob.style.left = isVerified ? '21px' : '3px';

        // update name badge
        const nameSpan = row.querySelector('.verify-name-span');
        if (nameSpan) {
          const existingBadge = nameSpan.querySelector('.verified-badge');
          if (isVerified && !existingBadge) {
            const b = document.createElement('span');
            b.className = 'verified-badge';
            b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
            nameSpan.appendChild(b);
          } else if (!isVerified && existingBadge) {
            existingBadge.remove();
          }
        }
      }
    };



    // Enter behavior differs by device:
    //  - Desktop / physical keyboard: Enter sends the message (Shift+Enter
    //    still makes a new line) — so a mouse click on Send isn't required.
    //  - Mobile / touch virtual keyboard: Enter always inserts a new line;
    //    sending only happens via a tap on the Send button. This avoids the
    //    on-screen keyboard's "send"/"go" key accidentally firing sends, and
    //    matches enterkeyhint="enter" set on the textarea above.
    // Detected independently here (not reused from isIOS below) so it's
    // available at the time this listener is registered, regardless of
    // script order. Deliberately UA-based only (no pointer:coarse check) —
    // many Windows laptops/2-in-1s report a coarse pointer even when used
    // with a physical keyboard, which was wrongly disabling Enter-to-send
    // on PCs.
    var isMobileInputDevice =
      /Android|iPhone|iPad|iPod|Mobile|Windows Phone/i.test(navigator.userAgent) ||
      (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPadOS

    messageInput.addEventListener('keydown', function(e) {
      if (imageStagingModal && imageStagingModal.classList.contains('active')) {
        if (e.key === 'Enter') {
          e.preventDefault();
          e.stopPropagation();
          if (imageStagingSendBtn && !imageStagingSendBtn.disabled) {
            imageStagingSendBtn.click();
          }
        }
        return;
      }
      if (e.key === 'Enter' && !e.shiftKey && !isMobileInputDevice) {
        e.preventDefault();
        document.getElementById('sendButton').click();
      }
    });

    // Only setup clear functionality if user is admin and modal exists.
    // (No longer gated on a header button — /clear command calls showModal() directly.)
    if (isAdmin && confirmModal && cancelClear && confirmClear && secretInput) {
      // Secret key validation (AJAX to validate_secret.php)
      secretInput.addEventListener('input', function() {
        if (secretInput.value.length === 0) {
          confirmClear.disabled = true;
          secretError.style.display = 'none';
          secretError.textContent = '';
          return;
        }

        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'validate_secret.php', true);
        xhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
          if (this.status === 200) {
            try {
              const res = JSON.parse(this.responseText);
              confirmClear.disabled = !res.valid;
              if (res.valid) {
                secretError.style.display = 'block';
                secretError.textContent = 'Correct secret key';
                secretError.style.color = 'green';
              } else {
                secretError.style.display = 'block';
                secretError.textContent = 'Invalid secret key';
                secretError.style.color = 'red';
              }
            } catch (e) {
              confirmClear.disabled = true;
              secretError.style.display = 'block';
              secretError.textContent = 'Invalid secret key';
              secretError.style.color = 'red';
            }
          } else {
            confirmClear.disabled = true;
            secretError.style.display = 'block';
            secretError.textContent = 'Invalid secret key';
            secretError.style.color = 'red';
          }
        };
        xhr.send('secretKey=' + encodeURIComponent(secretInput.value));
      });

      // Allow Enter key to trigger delete if secret is correct
      secretInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          if (confirmClear.disabled) {
            secretError.style.display = 'block';
            secretInput.focus();
            return;
          }
          deleteChat();
        }
      });

      cancelClear.addEventListener("click", closeModal);
      confirmClear.addEventListener("click", function() {
        if (confirmClear.disabled) {
          secretError.style.display = 'block';
          secretInput.focus();
          return;
        }

        // Revalidate the secret key via AJAX before proceeding
        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'validate_secret.php', true);
        xhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
          if (this.status === 200) {
            try {
              const res = JSON.parse(this.responseText);
              if (!res.valid) {
                secretError.style.display = 'block';
                secretInput.focus();
                return;
              }
              // Proceed with deletion if valid
              deleteChat();
            } catch (e) {
              secretError.style.display = 'block';
              secretInput.focus();
            }
          } else {
            secretError.style.display = 'block';
            secretInput.focus();
          }
        };
        xhr.onerror = function() {
          // Handle network errors
          secretError.style.display = 'block';
          secretInput.focus();
        };
        xhr.send('secretKey=' + encodeURIComponent(secretInput.value));
      });
      
    }

    // ── "/backup" modal wiring (mirrors the /clear wiring above) ──────────────
    const backupConfirmModalEl = document.getElementById('backupConfirmModal');
    const backupSecretInputEl  = document.getElementById('backupSecretInput');
    const backupSecretErrorEl  = document.getElementById('backupSecretError');
    const confirmBackupBtn     = document.getElementById('confirmBackup');
    const cancelBackupBtn      = document.getElementById('cancelBackup');

    if (isAdmin && backupConfirmModalEl && cancelBackupBtn && confirmBackupBtn && backupSecretInputEl) {
      backupSecretInputEl.addEventListener('input', function() {
        if (backupSecretInputEl.value.length === 0) {
          confirmBackupBtn.disabled = true;
          backupSecretErrorEl.style.display = 'none';
          backupSecretErrorEl.textContent = '';
          return;
        }

        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'validate_secret.php', true);
        xhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
          if (this.status === 200) {
            try {
              const res = JSON.parse(this.responseText);
              confirmBackupBtn.disabled = !res.valid;
              backupSecretErrorEl.style.display = 'block';
              backupSecretErrorEl.textContent = res.valid ? 'Correct secret key' : 'Invalid secret key';
              backupSecretErrorEl.style.color = res.valid ? 'green' : 'red';
            } catch (e) {
              confirmBackupBtn.disabled = true;
              backupSecretErrorEl.style.display = 'block';
              backupSecretErrorEl.textContent = 'Invalid secret key';
              backupSecretErrorEl.style.color = 'red';
            }
          } else {
            confirmBackupBtn.disabled = true;
            backupSecretErrorEl.style.display = 'block';
            backupSecretErrorEl.textContent = 'Invalid secret key';
            backupSecretErrorEl.style.color = 'red';
          }
        };
        xhr.send('secretKey=' + encodeURIComponent(backupSecretInputEl.value));
      });

      backupSecretInputEl.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          if (confirmBackupBtn.disabled) {
            backupSecretErrorEl.style.display = 'block';
            backupSecretInputEl.focus();
            return;
          }
          runBackup();
        }
      });

      cancelBackupBtn.addEventListener('click', closeBackupConfirmModal);
      confirmBackupBtn.addEventListener('click', function() {
        if (confirmBackupBtn.disabled) {
          backupSecretErrorEl.style.display = 'block';
          backupSecretInputEl.focus();
          return;
        }
        runBackup();
      });
    }

    const backupAlreadyDoneModalEl = document.getElementById('backupAlreadyDoneModal');

    // User Mention Autocomplete System Completely Removed

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        if (confirmModal && confirmModal.classList.contains('active') && isAdmin) {
          closeModal();
        }
        if (backupConfirmModalEl && backupConfirmModalEl.classList.contains('active') && isAdmin) {
          closeBackupConfirmModal();
        }
        if (backupAlreadyDoneModalEl && backupAlreadyDoneModalEl.classList.contains('active') && isAdmin) {
          closeBackupAlreadyDoneModal();
        }
        if (logoutModal && logoutModal.classList.contains('active')) {
          closeLogoutModal();
        }
        if (notifyContentModal && notifyContentModal.classList.contains('active')) {
          closeNotifyContentModal();
        }
        if (readMoreModal && readMoreModal.classList.contains('active')) {
          closeReadMoreModal();
        }
      }
      
      // Press Space or Enter only when scroll indicator itself is focused and visible
      if ((e.key === ' ' || e.key === 'Enter') && document.activeElement === scrollIndicator && scrollIndicator.classList.contains('visible')) {
        e.preventDefault();
        returnToLatestChat();
      }
      
      // Prevent clear chat shortcuts for non-admins
      if (!isAdmin && (e.ctrlKey && e.key === 'Delete')) {
        e.preventDefault();
        alert("Only administrators can clear the chat.");
      }
    });
    
    // ==========================================================================
    // FILE UPLOAD — Drag-and-Drop + Attachment Button
    // ==========================================================================

    // ── Rejected executable/script extensions ──────────────────────────────────
    const REJECTED_EXTS = new Set([
      'exe','bat','cmd','sh','bash','zsh',
      'php','php3','php4','php5','phtml','phar',
      'pl','py','rb','go','swift',
      'js','ts','jsx','tsx',
      'jar','class',
      'msi','vbs','vbe','wsf','ws','wsc',
      'scr','com','pif','gadget',
      'ps1','ps2','psm1','psd1',
      'msc','hta','cpl','inf','reg',
      'lnk','url',
      'asp','aspx','jsp','jspx',
      'dll','so','ko','sys','drv',
      'cgi','fcgi',
    ]);

    // ── Image extensions (same list as PHP) ────────────────────────────────────
    const IMAGE_EXTS = new Set(['jpg','jpeg','png','gif','webp','bmp','svg','ico']);

    function isImageFile(file) {
      const ext = (file.name.split('.').pop() || '').toLowerCase();
      return IMAGE_EXTS.has(ext);
    }

    const dropOverlay       = document.getElementById('dropOverlay');
    const fileAttachInput   = document.getElementById('fileAttachmentInput');

    // ── Global Drag-Start Guard: strictly block dragging header profiles & avatars ──
    document.addEventListener('dragstart', function(e) {
      const target = e.target;
      if (target && (target.closest?.('#chatHeaderAvatar, .header-avatar, .header-left') || (target.classList && target.classList.contains('avatar-img')))) {
        e.preventDefault();
        return false;
      }
    }, false);

    // ── Helper: distinguish real OS file drops from internal web element drags ──
    function isFileDrag(e) {
      if (!e || !e.dataTransfer) return false;
      const types = e.dataTransfer.types;
      if (!types) return false;
      if (Array.isArray(types)) {
        return types.includes('Files');
      }
      if (typeof types.contains === 'function') {
        return types.contains('Files');
      }
      return Array.from(types).indexOf('Files') !== -1;
    }

    // ── Drag counter (prevents overlay flicker on child-enter/leave) ───────────
    let dragCount = 0;

    chatBox.addEventListener('dragenter', function(e) {
      e.preventDefault();
      if (!isFileDrag(e)) return;
      dragCount++;
      if (dropOverlay) dropOverlay.classList.add('visible');
    }, false);

    chatBox.addEventListener('dragleave', function(e) {
      e.preventDefault();
      dragCount--;
      if (dragCount <= 0) {
        dragCount = 0;
        if (dropOverlay) dropOverlay.classList.remove('visible');
      }
    }, false);

    chatBox.addEventListener('dragover', function(e) {
      e.preventDefault();
      if (!isFileDrag(e)) {
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'none';
        return;
      }
      if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
    }, false);

    chatBox.addEventListener('drop', function(e) {
      e.preventDefault();
      dragCount = 0;
      if (dropOverlay) dropOverlay.classList.remove('visible');
      if (!isFileDrag(e)) return;
      const files = e.dataTransfer ? Array.from(e.dataTransfer.files) : [];
      if (files.length === 0) return;

      // All dropped files (images and any other type) go into the staging
      // modal so the user can review them — and drag & drop in a few more —
      // before anything is actually sent.
      openImageStagingModal(files);
    }, false);

    // ── File input (attachment button) ─────────────────────────────────────────
    // Selecting file(s) via the attach button no longer sends immediately —
    // they're staged in the modal first so the user can review/remove them
    // and confirm with "Send". Same behavior on mobile, since it's the same
    // input/modal, just triggered via the mobile-friendly tap listener below.
    if (fileAttachInput) {
      fileAttachInput.addEventListener('change', function() {
        const files = Array.from(this.files || []);
        if (files.length > 0) openImageStagingModal(files);
        this.value = ''; // reset so same file can be re-picked
      });
    }

    // ── Mobile-friendly tap listener for the attach button ───────────────────
    const attachBtn = document.getElementById('attachBtn');
    if (attachBtn && fileAttachInput) {
      attachBtn.addEventListener('click', function(e) {
        e.preventDefault();
        fileAttachInput.click();
      });
    }

    // ==========================================================================
    // IMAGE STAGING MODAL — drop an image, then drop in more before sending
    // ==========================================================================
    const imageStagingModal        = document.getElementById('imageStagingModal');
    const imageStagingDropzone     = document.getElementById('imageStagingDropzone');
    const imageStagingGrid         = document.getElementById('imageStagingGrid');
    const imageStagingCaptionInput = document.getElementById('imageStagingCaptionInput');
    const imageStagingFileInput    = document.getElementById('imageStagingFileInput');
    const imageStagingCancelBtn    = document.getElementById('imageStagingCancelBtn');
    const imageStagingSendBtn      = document.getElementById('imageStagingSendBtn');

    let stagedImages     = []; // { id, file, url }
    let stagedImageSeq   = 0;
    let stagingDragCount = 0;  // prevents dropzone flicker on child enter/leave

    function renderImageStagingGrid() {
      if (!imageStagingGrid) return;

      if (stagedImages.length === 0) {
        imageStagingGrid.innerHTML = '<div class="image-staging-empty">No files added yet.</div>';
        if (imageStagingSendBtn) imageStagingSendBtn.disabled = true;
        return;
      }

      if (imageStagingSendBtn) imageStagingSendBtn.disabled = false;
      imageStagingGrid.innerHTML = stagedImages.map(function(item) {
        if (item.isImage) {
          return '<div class="image-staging-thumb" data-id="' + item.id + '">' +
                   '<img src="' + item.url + '" alt="">' +
                   '<button type="button" class="image-staging-remove" data-id="' + item.id + '" title="Remove" aria-label="Remove file">&times;</button>' +
                 '</div>';
        }

        // Non-image files get a generic file card: icon + extension badge + name.
        const fullName = item.file.name || 'file';
        const shortName = fullName.length > 22 ? fullName.substring(0, 19).trim() + '...' : fullName;
        const extLabel = (item.ext || 'file').toUpperCase().substring(0, 5);
        return '<div class="image-staging-thumb image-staging-file" data-id="' + item.id + '">' +
                 '<div class="image-staging-file-inner">' +
                   '<div class="image-staging-file-icon">' +
                     '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="14 2 14 8 20 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
                     '<span class="image-staging-file-ext">' + escapeHtml(extLabel) + '</span>' +
                   '</div>' +
                   '<span class="image-staging-file-name" title="' + escapeHtml(fullName) + '">' + escapeHtml(shortName) + '</span>' +
                 '</div>' +
                 '<button type="button" class="image-staging-remove" data-id="' + item.id + '" title="Remove" aria-label="Remove file">&times;</button>' +
               '</div>';
      }).join('');

      imageStagingGrid.querySelectorAll('.image-staging-remove').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          removeStagedImage(this.getAttribute('data-id'));
        });
      });

      updateStagingGridMaxHeight();
    }

    // Caps the staging grid to exactly 2 rows (3 columns × 2 rows = 6
    // thumbnails) of visible height — anything beyond that scrolls, with
    // the scrollbar itself hidden via the shared modal CSS rule. Computed
    // from the actual rendered thumb size (which is a % of the grid width,
    // so it scales with screen size) rather than a hardcoded pixel value,
    // so it stays exactly 6-visible on any viewport, including mobile.
    const STAGING_ROWS_VISIBLE = 2; // 3 cols × 2 rows = 6 thumbnails before scroll
    function updateStagingGridMaxHeight() {
      if (!imageStagingGrid) return;
      const firstThumb = imageStagingGrid.querySelector('.image-staging-thumb');
      if (!firstThumb) {
        imageStagingGrid.style.maxHeight = '';
        return;
      }
      const rowHeight = firstThumb.getBoundingClientRect().height;
      if (!rowHeight) return;
      const gridStyles = getComputedStyle(imageStagingGrid);
      const rowGap = parseFloat(gridStyles.rowGap || gridStyles.gap) || 0;
      const maxHeight = (rowHeight * STAGING_ROWS_VISIBLE) + (rowGap * (STAGING_ROWS_VISIBLE - 1));
      imageStagingGrid.style.maxHeight = Math.ceil(maxHeight) + 'px';
    }

    // Recompute on resize/orientation-change while the modal is open, since
    // the thumb size (and therefore the 6-item cutoff) is width-dependent.
    window.addEventListener('resize', function() {
      if (imageStagingModal && imageStagingModal.classList.contains('active')) {
        updateStagingGridMaxHeight();
      }
    });

    function addImagesToStaging(files) {
      const rejected = [];
      let acceptedCount = 0;
      for (const file of files) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (REJECTED_EXTS.has(ext)) { rejected.push(file.name); continue; }
        acceptedCount++;
        stagedImageSeq++;
        const isImg = isImageFile(file);
        stagedImages.push({
          id: 'simg_' + stagedImageSeq,
          file: file,
          url: isImg ? URL.createObjectURL(file) : null, // only images get a preview thumbnail
          isImage: isImg,
          ext: ext
        });
      }
      if (rejected.length > 0) {
        showUploadErrorModal(rejected.map(f => `'${f}' was rejected: executable or script files are not allowed.`));
      }
      renderImageStagingGrid();
      return acceptedCount;
    }

    function removeStagedImage(id) {
      const idx = stagedImages.findIndex(i => i.id === id);
      if (idx === -1) return;
      if (stagedImages[idx].url) URL.revokeObjectURL(stagedImages[idx].url);
      stagedImages.splice(idx, 1);
      renderImageStagingGrid();
    }

    function openImageStagingModal(files) {
      if (isAdminAllChatsView || activeAdminConv) return;
      if (!activeDM && !isGlobalChat) return;

      const acceptedCount = addImagesToStaging(files);

      // If every dropped/selected file was rejected (e.g. executable/script
      // extensions), addImagesToStaging() already showed the error modal —
      // don't also pop open the staging modal with nothing valid in it.
      if (acceptedCount === 0) return;

      if (imageStagingModal) {
        imageStagingModal.style.display = 'flex';
        imageStagingModal.classList.add('active');
        imageStagingModal.setAttribute('aria-hidden', 'false');

        // Pre-fill caption if user had already typed something in the main chat input
        if (imageStagingCaptionInput) {
          if (messageInput && messageInput.value.trim() !== '' && !imageStagingCaptionInput.value.trim()) {
            imageStagingCaptionInput.value = messageInput.value.trim();
          }
          if (!imageStagingCaptionInput.value.trim()) {
            imageStagingCaptionInput.style.height = '40px';
          } else {
            imageStagingCaptionInput.style.height = 'auto';
            imageStagingCaptionInput.style.height = Math.min(Math.max(imageStagingCaptionInput.scrollHeight, 40), 120) + 'px';
          }
          setTimeout(function() {
            imageStagingCaptionInput.focus();
          }, 60);
        } else if (imageStagingSendBtn) {
          setTimeout(function() {
            if (imageStagingSendBtn && !imageStagingSendBtn.disabled) {
              imageStagingSendBtn.focus();
            }
          }, 50);
        }
      }
    }

    function closeImageStagingModal(clearImages) {
      if (imageStagingModal) {
        imageStagingModal.classList.remove('active');
        imageStagingModal.setAttribute('aria-hidden', 'true');
        setTimeout(function() {
          if (!imageStagingModal.classList.contains('active')) imageStagingModal.style.display = 'none';
        }, 300); // matches .modal { transition: all 0.3s ease; }
      }
      if (clearImages) {
        stagedImages.forEach(function(item) { if (item.url) URL.revokeObjectURL(item.url); });
        stagedImages = [];
        renderImageStagingGrid();
      }
      if (imageStagingCaptionInput) {
        imageStagingCaptionInput.value = '';
        imageStagingCaptionInput.style.height = '40px';
      }
      if (imageStagingDropzone) imageStagingDropzone.classList.remove('drag-active');
      stagingDragCount = 0;
    }

    if (imageStagingCancelBtn) {
      imageStagingCancelBtn.addEventListener('click', function() {
        closeImageStagingModal(true);
      });
    }

    if (imageStagingSendBtn) {
      imageStagingSendBtn.addEventListener('click', function() {
        if (stagedImages.length === 0) return;

        // Every file is uploaded in whatever batches make sense for the
        // upload request itself, but the server now always saves ONE
        // message per file (never a shared grid bundle) — so each image
        // ends up individually reply-able, same as any other message.
        const allFiles = stagedImages.map(function(item) { return item.file; });
        const captionText = imageStagingCaptionInput ? imageStagingCaptionInput.value.trim() : '';

        uploadAndSend(allFiles, captionText);

        if (captionText && messageInput) {
          messageInput.value = '';
          messageInput.style.height = 'auto';
          if (typeof renderMentionHighlight === 'function') renderMentionHighlight();
        }

        closeImageStagingModal(true);
      });
    }

    if (imageStagingCaptionInput) {
      imageStagingCaptionInput.addEventListener('input', function() {
        if (!this.value.trim()) {
          this.style.height = '40px';
          return;
        }
        this.style.height = 'auto';
        this.style.height = Math.min(Math.max(this.scrollHeight, 40), 120) + 'px';
      });
    }

    // Keyboard shortcut: Press Enter to send files while imageStagingModal is open, Esc to cancel
    document.addEventListener('keydown', function(e) {
      if (!imageStagingModal || !imageStagingModal.classList.contains('active')) return;

      if (e.key === 'Enter') {
        if (e.shiftKey) return; // Allow multiline in caption textarea
        e.preventDefault();
        e.stopPropagation();
        if (imageStagingSendBtn && !imageStagingSendBtn.disabled) {
          imageStagingSendBtn.click();
        }
      } else if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        closeImageStagingModal(true);
      }
    }, true);

    if (imageStagingFileInput) {
      imageStagingFileInput.addEventListener('change', function() {
        const files = Array.from(this.files || []);
        if (files.length > 0) addImagesToStaging(files);
        this.value = ''; // allow re-picking the same file
      });
    }

    if (imageStagingDropzone) {
      // The dropzone doubles as a <label> for the hidden file input (click
      // = browse); these listeners only add the drag & drop behavior.
      imageStagingDropzone.addEventListener('dragenter', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if (!isFileDrag(e)) return;
        stagingDragCount++;
        imageStagingDropzone.classList.add('drag-active');
      }, false);

      imageStagingDropzone.addEventListener('dragleave', function(e) {
        e.preventDefault();
        e.stopPropagation();
        stagingDragCount--;
        if (stagingDragCount <= 0) {
          stagingDragCount = 0;
          imageStagingDropzone.classList.remove('drag-active');
        }
      }, false);

      imageStagingDropzone.addEventListener('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if (!isFileDrag(e)) {
          if (e.dataTransfer) e.dataTransfer.dropEffect = 'none';
          return;
        }
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
      }, false);

      imageStagingDropzone.addEventListener('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        stagingDragCount = 0;
        imageStagingDropzone.classList.remove('drag-active');
        if (!isFileDrag(e)) return;
        const files = e.dataTransfer ? Array.from(e.dataTransfer.files) : [];
        if (files.length > 0) addImagesToStaging(files);
      }, false);
    }

    // Also let the whole modal accept a drop anywhere over it, not just the
    // dropzone box itself, without triggering the underlying chat drop handler.
    if (imageStagingModal) {
      imageStagingModal.addEventListener('dragover', function(e) {
        e.preventDefault();
        if (!isFileDrag(e) && e.dataTransfer) e.dataTransfer.dropEffect = 'none';
      }, false);
      imageStagingModal.addEventListener('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if (!isFileDrag(e)) return;
        const files = e.dataTransfer ? Array.from(e.dataTransfer.files) : [];
        if (files.length > 0) addImagesToStaging(files);
      }, false);
    }

    // ── Clipboard Paste (Ctrl+V) → Send Files Modal ───────────────────────────
    // When the user pastes while inside a conversation (activeDM or isGlobalChat
    // is set) and the clipboard contains an image, the Send Files staging modal
    // opens automatically with the pasted image pre-attached — even when the
    // message box is focused. Text-only pastes (no image in clipboard) are
    // naturally unaffected because e.preventDefault() is only called after
    // image files are confirmed, so text keeps pasting normally everywhere.
    document.addEventListener('paste', function(e) {
      // Guard: only active when a DM or the global chat is open
      if (!activeDM && !isGlobalChat) return;
      if (isAdminAllChatsView || activeAdminConv) return;

      const items = e.clipboardData && e.clipboardData.items;
      if (!items || items.length === 0) return;

      // Collect all image items from the clipboard
      const imageFiles = [];
      for (let i = 0; i < items.length; i++) {
        const item = items[i];
        if (item.kind === 'file' && item.type && item.type.startsWith('image/')) {
          const blob = item.getAsFile();
          if (!blob) continue;

          // Derive a readable filename: pasted-image-<timestamp>.<ext>
          const ext = item.type.split('/')[1] || 'png';
          const safeName = 'pasted-image-' + Date.now() + '.' + ext;

          // ClipboardItem.getAsFile() returns a File-like Blob; we need a real
          // File so the staging modal's name/ext logic works correctly.
          const file = new File([blob], safeName, { type: item.type, lastModified: Date.now() });
          imageFiles.push(file);
        }
      }

      if (imageFiles.length === 0) return;

      // Prevent the browser from doing anything else with this paste event
      e.preventDefault();

      // Hand the file(s) to the existing staging modal — guards, rejection
      // checks, and grid rendering are all handled inside openImageStagingModal.
      openImageStagingModal(imageFiles);
    }, false);

    // ── Upload Progress & Error Modal Controls ────────────────────────────────
    function formatBytes(bytes) {
      if (!bytes || bytes <= 0) return '0 B';
      const k = 1024;
      const sizes = ['B', 'KB', 'MB', 'GB'];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      return (bytes / Math.pow(k, i)).toFixed(i === 0 ? 0 : 1) + ' ' + sizes[i];
    }

    function formatRemainingTime(seconds) {
      if (!isFinite(seconds) || seconds < 0) return '';
      if (seconds < 1) return 'Almost done...';
      if (seconds < 60) return Math.ceil(seconds) + 's remaining';
      const mins = Math.floor(seconds / 60);
      const secs = Math.ceil(seconds % 60);
      return mins + 'm ' + (secs > 0 ? (secs + 's ') : '') + 'remaining';
    }

    function showUploadingModal(names, totalSize) {
      const modal = document.getElementById('uploadingModal');
      const nameEl = document.getElementById('uploadingFileName');
      const bar = document.getElementById('uploadProgressBar');
      const text = document.getElementById('uploadProgressText');
      const stats = document.getElementById('uploadProgressStats');
      const eta = document.getElementById('uploadProgressEta');

      // Keep this label short and fixed-size no matter how many files were
      // selected or how long their names are — never join/list every name,
      // that's what was making the modal grow.
      let label = 'Uploading file...';
      if (Array.isArray(names) && names.length > 0) {
        if (names.length === 1) {
          const n = names[0] || '';
          label = 'Uploading ' + (n.length > 60 ? n.substring(0, 60).trim() + '...' : n);
        } else {
          label = 'Uploading ' + names.length + ' files...';
        }
      } else if (typeof names === 'string' && names.trim() !== '') {
        label = names.length > 60 ? names.substring(0, 60).trim() + '...' : names;
      }
      if (nameEl) nameEl.textContent = label;
      if (bar) bar.style.width = '0%';
      if (text) text.textContent = '0%';
      if (stats) stats.textContent = (totalSize && totalSize > 0) ? ('0 B / ' + formatBytes(totalSize)) : 'Starting upload...';
      if (eta) eta.textContent = 'Calculating remaining time...';
      if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
      }
    }

    function updateUploadProgress(percent, opts) {
      opts = opts || {};
      const bar = document.getElementById('uploadProgressBar');
      const text = document.getElementById('uploadProgressText');
      const stats = document.getElementById('uploadProgressStats');
      const eta = document.getElementById('uploadProgressEta');

      const p = Math.min(100, Math.max(0, Math.round(percent)));
      if (bar) bar.style.width = p + '%';
      if (text) text.textContent = p + '%';

      if (stats) {
        if (opts.loaded !== undefined && opts.total !== undefined) {
          const sizeStr = formatBytes(opts.loaded) + ' / ' + formatBytes(opts.total);
          const speedStr = (opts.speed && opts.speed > 0) ? ' • ' + formatBytes(opts.speed) + '/s' : '';
          stats.textContent = sizeStr + speedStr;
        } else if (opts.customStatus) {
          stats.textContent = opts.customStatus;
        }
      }

      if (eta) {
        if (opts.etaText) {
          eta.textContent = opts.etaText;
        } else if (opts.remainingSec !== undefined) {
          eta.textContent = formatRemainingTime(opts.remainingSec);
        } else if (p >= 100) {
          eta.textContent = 'Processing file on server...';
        }
      }
    }

    function closeUploadingModal() {
      const modal = document.getElementById('uploadingModal');
      if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('active');
      }
    }

    function formatErrorMessage(str, maxLen = 160) {
      str = (str || '').trim();
      if (str.length > maxLen) {
        return str.substring(0, maxLen).trim() + '.......';
      }
      return str;
    }

    // Keeps the modal a fixed, predictable size no matter how many errors
    // come back or how long a filename is. If the error list would be too
    // long/verbose to show cleanly, we collapse it to one short generic
    // line instead of letting the modal grow or silently clipping items.
    const UPLOAD_ERROR_MAX_ITEMS = 3;       // max individual lines to list
    const UPLOAD_ERROR_MAX_CHARS = 200;     // combined chars before we collapse

    function showUploadErrorModal(errors) {
      closeUploadingModal();
      const modal = document.getElementById('uploadErrorModal');
      const listEl = document.getElementById('uploadErrorList');
      if (listEl) {
        let items = [];
        if (Array.isArray(errors)) {
          items = errors.map(e => (e || '').toString().trim()).filter(Boolean);
        } else if (typeof errors === 'string' && errors.trim() !== '') {
          items = [errors.trim()];
        }

        const combinedLength = items.reduce((sum, e) => sum + e.length, 0);
        const tooMuch = items.length > UPLOAD_ERROR_MAX_ITEMS || combinedLength > UPLOAD_ERROR_MAX_CHARS;

        if (items.length === 0) {
          listEl.textContent = 'Failed to upload file(s). Please try again.';
        } else if (tooMuch) {
          listEl.innerHTML = `<div class="upload-error-item">File is too large.</div>`;
        } else {
          listEl.innerHTML = items.map(e => `<div class="upload-error-item">${escapeHtml(formatErrorMessage(e))}</div>`).join('');
        }
      }
      if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
      }
    }

    function closeUploadErrorModal() {
      const modal = document.getElementById('uploadErrorModal');
      if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('active');
      }
    }

    function showEditExpiredModal(msg, title) {
      const modal = document.getElementById('editExpiredModal');
      const titleEl = document.getElementById('editExpiredTitle');
      const bodyEl = document.getElementById('editExpiredBody');
      if (titleEl) {
        titleEl.textContent = title || 'Edit Expired';
      }
      if (bodyEl) {
        bodyEl.textContent = msg || 'Messages cannot be edited after 2 minutes.';
      }
      if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
      }
    }

    function showEditLimitModal(msg) {
      showEditExpiredModal(msg || 'Messages can only be edited up to 3 times.', 'Edit Limit Reached');
    }

    function showEmojiLimitModal(limit) {
      const max = limit || getMaxEmojisPerMessage();
      showEditExpiredModal(
        `You can only send up to ${max} emojis per message.`,
        'Too Many Emojis'
      );
    }

    function closeEditExpiredModal() {
      const modal = document.getElementById('editExpiredModal');
      if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('active');
      }
    }
    window.showEditExpiredModal = showEditExpiredModal;
    window.showEditLimitModal = showEditLimitModal;
    window.closeEditExpiredModal = closeEditExpiredModal;

    // ── Scroll anchoring for content that resizes above the viewport ──────
    // The backread "glitch": messages are prepended above the current
    // scroll position, and their image thumbnails don't have a reserved
    // size (CSS is just `height:auto`), so each one pops from ~0px to its
    // real height the moment it finishes decoding. Because that happens
    // above where the user is currently looking, the browser's own scroll
    // anchoring doesn't always keep up with several images resolving in
    // quick succession, and the chat visibly jumps.
    //
    // ResizeObserver reports the element's actual box size on every change
    // regardless of *why* it changed (image decode, GIF frame swap, etc.),
    // so instead of guessing "before" and "after" heights around a single
    // load event, this keeps watching and compensates chatBox.scrollTop by
    // the exact delta whenever the resize happened above the visible area.
    // Growth at or below the visible area is left alone — that's normal
    // content arriving and shouldn't move anything.
    const scrollAnchorHeights = new WeakMap();
    window.scrollAnchorHeights = scrollAnchorHeights;
    const scrollAnchorObserver = ('ResizeObserver' in window) ? new ResizeObserver(function(entries) {
      if (!chatBox) return;
      const chatRect = chatBox.getBoundingClientRect();
      const viewingOlder = (isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder)) || userScrolledUp;
      const shouldPinBottom = !viewingOlder && shouldAutoScroll && !(isTouchDown || window.isTouchDown || isUserScrollingOrTouching || window.isUserScrollingOrTouching) && !window.replyJumpActive;
      let resizedWhilePinned = false;
      entries.forEach(function(entry) {
        const el = entry.target;
        const newHeight = entry.contentRect.height;
        const prevHeight = scrollAnchorHeights.get(el);
        scrollAnchorHeights.set(el, newHeight);
        if (prevHeight === undefined) return; // first measurement is just the baseline
        const delta = newHeight - prevHeight;
        if (!delta) return;
        // Skip detached elements — filtered-out duplicate messages are not inserted
        // into the DOM but their images may still be observed. A detached element's
        // getBoundingClientRect().bottom is 0, which is always <= chatRect.top + 2
        // (since chatBox sits below the page top), causing phantom scrollTop bumps.
        if (!el.isConnected) return;
        if (shouldPinBottom) {
          resizedWhilePinned = true;
          return;
        }
        const elRect = el.getBoundingClientRect();
        const prevBottom = elRect.bottom - delta;
        // Only adjust scrollTop when the resized element sat strictly above the top edge of #chat-box
        if (prevBottom <= chatRect.top + 4) {
          chatBox.scrollTop = Math.max(0, chatBox.scrollTop + delta);
        }
      });
      if (resizedWhilePinned) {
        chatBox.scrollTop = chatBox.scrollHeight;
        hideScrollIndicator();
      }
    }) : null;
    window.scrollAnchorObserver = scrollAnchorObserver;

    function attachImageLoadListeners() {
      if (!chatBox) return;
      chatBox.querySelectorAll('img:not(.avatar-img)').forEach(img => {
        if (img.dataset.scrollListener) return;
        img.dataset.scrollListener = '1';
        if (scrollAnchorObserver) {
          scrollAnchorHeights.set(img, img.getBoundingClientRect().height);
          scrollAnchorObserver.observe(img);
        }
        img.addEventListener('load', () => {
          const viewingOlderNow = isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder);
          if (!viewingOlderNow && !userScrolledUp && shouldAutoScroll && !(isTouchDown || window.isTouchDown || isUserScrollingOrTouching || window.isUserScrollingOrTouching) && !window.replyJumpActive) {
            scrollToBottom(true, true, false);
          }
        });
      });

      if (typeof observeLazyImages === 'function') {
        observeLazyImages();
      }
      if (typeof applyKnownUnavailableImages === 'function') {
        applyKnownUnavailableImages();
      }
      // Verify newly rendered media once over WebSocket (debounced, only if media exists)
      if (chatBox.querySelector('.chat-viewable-image:not([data-ws-verified]), .chat-image-lazy-load:not([data-ws-verified])')) {
        chatBox.querySelectorAll('.chat-viewable-image:not([data-ws-verified]), .chat-image-lazy-load:not([data-ws-verified])').forEach(el => {
          el.setAttribute('data-ws-verified', '1');
        });
        scheduleVerifyChatImages(600);
      }
    }

    // ── Core upload handler ───────────────────────────────────────────────────
    // NOTE: no longer called directly from the attach button or from
    // drag-and-drop — both now route through openImageStagingModal() so
    // every file (image or not) is staged/previewed before it's sent.
    // Left in place since uploadAndSend() (which it calls) is still used
    // by the staging modal's Send button.
    function handleFileUploads(files) {
      if (isAdminAllChatsView || activeAdminConv) {
        return;
      }

      if (!activeDM && !isGlobalChat) {
        return;
      }

      // Separate rejected and accepted files
      const rejected = [];
      const accepted = [];
      for (const file of files) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (REJECTED_EXTS.has(ext)) {
          rejected.push(file.name);
        } else {
          accepted.push(file);
        }
      }

      // If there are rejected files, inform the user via Error Modal
      if (rejected.length > 0) {
        showUploadErrorModal(rejected.map(f => `'${f}' was rejected: executable or script files are not allowed.`));
        if (accepted.length === 0) return;
      }

      // Split accepted files: images in one batch, other files individually
      const imageBatch = accepted.filter(f => IMAGE_EXTS.has((f.name.split('.').pop()||'').toLowerCase()));
      const otherFiles = accepted.filter(f => !IMAGE_EXTS.has((f.name.split('.').pop()||'').toLowerCase()));

      // Upload image batch as a single grid message (if there are images)
      if (imageBatch.length > 0) {
        uploadAndSend(imageBatch, true);
      }

      // Upload each non-image file individually
      for (const file of otherFiles) {
        uploadAndSend([file], false);
      }
    }

    // ── Upload files → save message ───────────────────────────────────────────
    function uploadAndSend(fileList, captionMessage) {
      if (isAdminAllChatsView || activeAdminConv) {
        return;
      }

      if (typeof captionMessage === 'string' && captionMessage.trim() !== '') {
        const maxEmojis = getMaxEmojisPerMessage();
        if (countEmojisInMessage(captionMessage) > maxEmojis) {
          showEmojiLimitModal(maxEmojis);
          return;
        }
      }

      shouldAutoScroll = true;
      userScrolledUp   = false;

      // Capture + clear any active reply before the async upload starts, so
      // a second reply started while this one is still uploading can't leak
      // into this batch. The server only attaches it to the first message
      // it saves out of this batch (the first file) —
      // see send.php / send_dm.php.
      const replyForThisSend = (replyState && !editingMsgId) ? replyState.msgId : null;
      if (replyForThisSend) hideReplyBanner();

      // Build FormData
      const fd = new FormData();
      fd.append('chat_type', isGlobalChat ? 'global' : 'dm');
      if (!isGlobalChat && typeof activeDMAccountId !== 'undefined' && activeDMAccountId) {
        fd.append('target_id', activeDMAccountId);
      }
      let totalBytes = 0;
      const names = [];
      for (const file of fileList) {
        fd.append('files[]', file);
        names.push(file.name);
        totalBytes += (file.size || 0);
      }

      showUploadingModal(names, totalBytes);

      // POST to upload.php
      const xhr = new XMLHttpRequest();
      xhr.open('POST', 'upload.php', true);

      const uploadStartTime = performance.now();
      let lastTime = uploadStartTime;
      let lastLoaded = 0;
      let smoothedSpeed = 0;

      if (xhr.upload) {
        xhr.upload.onprogress = function(e) {
          if (e.lengthComputable && e.total > 0) {
            const now = performance.now();
            const timeDiff = (now - lastTime) / 1000;
            const totalElapsed = (now - uploadStartTime) / 1000;

            if (timeDiff >= 0.15 || e.loaded === e.total) {
              const instantSpeed = (e.loaded - lastLoaded) / Math.max(timeDiff, 0.05);
              smoothedSpeed = smoothedSpeed === 0 ? instantSpeed : (smoothedSpeed * 0.7 + instantSpeed * 0.3);
              lastTime = now;
              lastLoaded = e.loaded;
            }

            const currentSpeed = smoothedSpeed > 0 ? smoothedSpeed : (e.loaded / Math.max(totalElapsed, 0.05));
            const remainingBytes = Math.max(0, e.total - e.loaded);
            const remainingSec = currentSpeed > 0 ? (remainingBytes / currentSpeed) : 0;
            const percent = (e.loaded / e.total) * 100;

            if (percent >= 100) {
              updateUploadProgress(100, {
                loaded: e.total,
                total: e.total,
                speed: currentSpeed,
                etaText: 'Processing file on server...'
              });
            } else {
              updateUploadProgress(percent, {
                loaded: e.loaded,
                total: e.total,
                speed: currentSpeed,
                remainingSec: remainingSec
              });
            }
          }
        };
      }

      xhr.onload = function() {
        if (this.status !== 200) {
          showUploadErrorModal('Server returned error status: ' + this.status);
          return;
        }

        let result;
        try {
          let raw = this.responseText ? this.responseText.trim() : '';
          const jsonStart = raw.indexOf('{');
          const jsonEnd = raw.lastIndexOf('}');
          if (jsonStart !== -1 && jsonEnd !== -1 && jsonEnd > jsonStart) {
            raw = raw.slice(jsonStart, jsonEnd + 1);
          }
          result = JSON.parse(raw);
        } catch(e) {
          showUploadErrorModal('Failed to parse server response.');
          return;
        }

        if (!result.success || !result.uploaded || result.uploaded.length === 0) {
          showUploadErrorModal(result.errors || 'File upload failed or was rejected by server.');
          return;
        }

        updateUploadProgress(100, {
          customStatus: 'Sending message...',
          etaText: 'Finalizing upload...'
        });

        // Send the uploaded filenames as a message
        const uploadedFiles = result.uploaded;
        const filesPayload  = JSON.stringify(uploadedFiles);

        const sendXhr = new XMLHttpRequest();
        const sendUrl = isGlobalChat ? 'send.php' : 'send_dm.php';
        sendXhr.open('POST', sendUrl, true);
        sendXhr.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');

        let params = 'uploaded_files=' + encodeURIComponent(filesPayload);
        const trimmedCaption = (typeof captionMessage === 'string') ? captionMessage.trim() : '';
        if (trimmedCaption !== '') {
          params += '&message=' + encodeURIComponent(trimmedCaption);
        }
        if (isGlobalChat) {
          const targetConvId = (typeof getActiveChannelConvId === 'function')
            ? getActiveChannelConvId()
            : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
          params += '&conv_id=' + encodeURIComponent(targetConvId);
        }
        if (!isGlobalChat && (activeDM || activeDMAccountId)) {
          params += '&target_id=' + encodeURIComponent(activeDMAccountId || 0) + '&target_user=' + encodeURIComponent(activeDM || '');
        }
        if (replyForThisSend) {
          params += '&reply_to=' + encodeURIComponent(replyForThisSend);
        }

        sendXhr.onload = function() {
          updateUploadProgress(100, {
            customStatus: 'Complete',
            etaText: 'Done!'
          });
          setTimeout(function() {
            closeUploadingModal();
          }, 200);

          if (this.status === 200) {
            let resData = null;
            try { resData = JSON.parse(this.responseText); } catch(e) {}
            const wasViewingOlder = isGlobalChat ? gcViewingOlder : (activeAdminConv ? adminConvViewingOlder : dmViewingOlder);
            if (wasViewingOlder) {
              returnToLatestChat();
            } else {
              window.replyJumpActive = false;
              userScrolledUp = false;
              shouldAutoScroll = true;
              if (typeof resetChatScrollTouchFlags === 'function') resetChatScrollTouchFlags(false);
              scrollToBottom(true, true, true);
              hideScrollIndicator(true);

              // ── Immediate optimistic display of uploaded messages in chat UI ──
              const msgList = (resData && Array.isArray(resData.messages)) ? resData.messages : (resData && resData.message ? [resData.message] : []);
              if (msgList.length > 0 && chatBox) {
                const emptyChat = chatBox.querySelector('.empty-chat, #noChatSelectedState');
                if (emptyChat) emptyChat.remove();

                const d = new Date();
                const dateStr = d.toLocaleDateString('en-US', { timeZone: 'Asia/Manila', month: 'long', day: 'numeric', year: 'numeric' });
                const timeStr = d.toLocaleTimeString('en-US', { timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit', hour12: true });
                const fullTimeDisplay = `${dateStr} at ${timeStr}`;

                const curDisplayName = (typeof wsConfig !== 'undefined' && wsConfig && wsConfig.name)
                  ? wsConfig.name
                  : ((typeof userName !== 'undefined' && userName) ? userName : ((typeof nameInput !== 'undefined' && nameInput && nameInput.value.trim()) ? nameInput.value.trim() : 'You'));

                const curAvatarUrl = (typeof wsConfig !== 'undefined' && wsConfig && wsConfig.avatarUrl)
                  ? wsConfig.avatarUrl
                  : null;

                const curInitials = (typeof getInitials === 'function')
                  ? getInitials(curDisplayName)
                  : curDisplayName.slice(0, 2).toUpperCase();

                const curSenderId = (typeof wsConfig !== 'undefined' && wsConfig && wsConfig.accountId)
                  ? wsConfig.accountId
                  : (typeof myAccountId !== 'undefined' ? myAccountId : '');

                const senderLabel = curDisplayName.toLowerCase();

                const avatarInner = (typeof avatarInnerHtml === 'function')
                  ? avatarInnerHtml(curAvatarUrl, curInitials)
                  : (curAvatarUrl
                      ? `<img src="${escapeHtml(curAvatarUrl)}" class="avatar-img" alt="" loading="eager" referrerpolicy="no-referrer" draggable="false" ondragstart="return false;">`
                      : escapeHtml(curInitials));

                const senderAvatarHtml = `<div class="message-avatar" data-sender-name="${escapeHtml(curDisplayName)}">${avatarInner}</div>`;

                msgList.forEach(function(msgData) {
                  if (!msgData || !msgData.id) return;
                  if (chatBox.querySelector(`.message-container[data-msg-id="${msgData.id}"]`)) return;

                  const rawContent = msgData.plaintext || (typeof msgData.message === 'string' ? msgData.message : '');
                  const cleanBase = rawContent.replace(/_thumb\.webp$/, '.webp');
                  const thumbName = cleanBase.replace(/\.webp$/, '_thumb.webp');
                  const fnExt = (cleanBase.split('.').pop() || '').toLowerCase();
                  const isImg = msgData.type !== 'text' && (IMAGE_EXTS.has(fnExt) || cleanBase.endsWith('.webp'));
                  const isAudio = msgData.type !== 'text' && ((typeof AUDIO_EXTS !== 'undefined' && AUDIO_EXTS.has(fnExt)) || ['mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a', 'opus'].includes(fnExt));
                  const isText = (msgData.type === 'text') || (msgData.msg_type === 'text') || (!msgData.has_upload && !isImg && !isAudio && (cleanBase.indexOf('.') === -1 || cleanBase === trimmedCaption));

                  const msgEl = document.createElement('div');
                  msgEl.className = 'message-container sent msg-animate-sent';
                  msgEl.setAttribute('data-msg-id', msgData.id);
                  if (curSenderId) {
                    msgEl.setAttribute('data-sender-id', String(curSenderId));
                  }
                  msgEl.setAttribute('data-created-at', msgData.created_at || new Date().toISOString());
                  msgEl.setAttribute('data-created-time', String(Math.floor(Date.now() / 1000)));

                  const replyUuid = msgData.reply_to_msg_uuid || replyForThisSend;
                  if (replyUuid) {
                    msgEl.setAttribute('data-reply-to', replyUuid);
                  }

                  let optimisticReplyHtml = '';
                  const repSnippet = msgData.reply_snippet || (replyState && replyState.snippet) || '';
                  if (replyUuid && repSnippet) {
                    if (String(repSnippet).startsWith('image:')) {
                      const repImg = String(repSnippet).slice(6);
                      const cleanRep = repImg.replace(/_thumb\.webp$/, '.webp');
                      optimisticReplyHtml = `<div class="reply-quote reply-quote-image-container reply-quote-lazy-load" data-reply-to="${escapeHtml(replyUuid)}" data-reply-file="${escapeHtml(cleanRep)}" data-filename="${escapeHtml(cleanRep)}" onclick="loadCachedImage(this)" title="Click to load image from Google Drive"><div class="load-img-inner"><svg class="load-img-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg><span class="load-img-label">Load image</span></div></div>`;
                    } else {
                      optimisticReplyHtml = `<div class="reply-quote" data-reply-to="${escapeHtml(replyUuid)}"><div class="reply-quote-text">${escapeHtml(String(repSnippet).slice(0, 120))}</div></div>`;
                    }
                  }

                  if (isText) {
                    const textContent = rawContent;
                    const emojiOnlyClass = (typeof isEmojiOnly === 'function' && isEmojiOnly(textContent)) ? ' emoji-only' : '';
                    msgEl.innerHTML = senderAvatarHtml +
                      `<div class="bubble-wrapper">` +
                      `<div class="message-click-timestamp">${fullTimeDisplay}</div>` +
                      optimisticReplyHtml +
                      `<div class="message-bubble${emojiOnlyClass}">` +
                      `<div class="message-content">${escapeHtml(textContent)}</div>` +
                      `<div class="message-info"><span class="message-sender">${senderLabel}</span></div>` +
                      `</div></div>`;
                    chatBox.appendChild(msgEl);
                    const contentEl = msgEl.querySelector('.message-content');
                    if (contentEl) {
                      if (typeof linkifyContent === 'function') linkifyContent(contentEl);
                      if (typeof applyReadMoreToElement === 'function') applyReadMoreToElement(contentEl);
                    }
                  } else if (isImg) {
                    const imgUrl = 'uploads/' + encodeURIComponent(cleanBase);
                    msgEl.innerHTML = senderAvatarHtml +
                      `<div class="bubble-wrapper">` +
                      `<div class="message-click-timestamp show-timestamp">${fullTimeDisplay}</div>` +
                      optimisticReplyHtml +
                      `<div class="message-media">` +
                      `<img src="${imgUrl}" alt="${cleanBase}" class="chat-viewable-image" data-full-src="${imgUrl}" data-file-name="${cleanBase}" loading="eager" decoding="async" draggable="false" style="width:100%;max-width:240px;max-height:260px;height:auto;border-radius:12px;display:block;cursor:pointer;object-fit:cover;box-shadow:0 2px 8px rgba(0,0,0,0.18);" />` +
                      `<div class="message-info" style="padding:3px 2px;"><span class="message-sender">${senderLabel}</span></div>` +
                      `</div></div>`;
                    chatBox.appendChild(msgEl);
                    const renderedImg = msgEl.querySelector('img.chat-viewable-image');
                    if (renderedImg) {
                      scheduleImageCacheExpiry(renderedImg, cleanBase);
                    }
                  } else if (isAudio) {
                    const viewUrl = 'view_file.php?file=' + encodeURIComponent(cleanBase);
                    const mime = (typeof mimeMap !== 'undefined' && mimeMap[fnExt]) ? mimeMap[fnExt] : ('audio/' + fnExt);
                    msgEl.innerHTML = senderAvatarHtml +
                      `<div class="bubble-wrapper">` +
                      `<div class="message-click-timestamp show-timestamp">${fullTimeDisplay}</div>` +
                      optimisticReplyHtml +
                      `<div class="message-bubble">` +
                      `<div class="message-content">` +
                      `<div style="font-size:12px;margin-bottom:6px;font-weight:500;opacity:0.85;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(cleanBase)}</div>` +
                      `<audio controls preload="metadata" style="width:240px;max-width:100%;display:block;border-radius:6px;"><source src="${viewUrl}" type="${mime}"></audio>` +
                      `</div>` +
                      `<div class="message-info"><span class="message-sender">${senderLabel}</span></div>` +
                      `</div></div>`;
                    chatBox.appendChild(msgEl);
                  } else {
                    const viewUrl = 'view_file.php?file=' + encodeURIComponent(cleanBase);
                    msgEl.innerHTML = senderAvatarHtml +
                      `<div class="bubble-wrapper">` +
                      `<div class="message-click-timestamp show-timestamp">${fullTimeDisplay}</div>` +
                      optimisticReplyHtml +
                      `<div class="message-bubble">` +
                      `<div class="message-content"><a href="${viewUrl}" target="_blank" rel="noopener" style="color:white;text-decoration:underline;font-weight:500;font-size:13px;word-break:break-all;">${escapeHtml(cleanBase)}</a></div>` +
                      `<div class="message-info"><span class="message-sender">${senderLabel}</span></div>` +
                      `</div></div>`;
                    chatBox.appendChild(msgEl);
                  }
                });

                if (typeof applyAdminBadges === 'function') applyAdminBadges();
                attachImageLoadListeners();
                if (typeof updateSeenIndicator === 'function') updateSeenIndicator();
                if (typeof resetChatScrollTouchFlags === 'function') resetChatScrollTouchFlags(false);
                scrollToBottom(true, true, true);
              }

              const lastSnippet = trimmedCaption || 'Sent a file';
              if (isGlobalChat) {
                isLoadingGC = false;
                loadGlobalChat(false, false, true);
                const targetConvId = (typeof getActiveChannelConvId === 'function')
                  ? getActiveChannelConvId()
                  : (window.activeChannel === 'office' ? window.currentOfficeInfo?.conv_id : (window.activeChannel === 'gc' ? window.activeCustomGc?.conv_id : 'global'));
                if (targetConvId && (targetConvId.startsWith('gc_') || targetConvId.startsWith('office_'))) {
                  bumpSidebarUser(targetConvId, { lastMessage: lastSnippet });
                }
              } else if (activeDM || activeDMAccountId) {
                if (typeof dmMessageCache !== 'undefined') {
                  if (activeDM) dmMessageCache.delete(activeDM);
                  if (activeDMAccountId) dmMessageCache.delete(String(activeDMAccountId));
                }
                loadChatForced();
                if (activeDM) bumpSidebarUser(activeDM, { lastMessage: lastSnippet });
                else if (activeDMAccountId) bumpSidebarUser(String(activeDMAccountId), { lastMessage: lastSnippet });
              }
            }
          } else {
            showUploadErrorModal('Failed to save uploaded file message.');
          }
        };

        sendXhr.onerror = function() {
          closeUploadingModal();
          showUploadErrorModal('Network error while saving message.');
        };

        sendXhr.send(params);
      };

      xhr.onerror = function() {
        closeUploadingModal();
        showUploadErrorModal('Network error while uploading file(s).');
      };

      xhr.send(fd);
    }

    // Prevent zoom on input focus (iOS)
    document.addEventListener('touchstart', function() {}, {passive: true});


    // ── iOS Safari keyboard fix ──
    // On iOS, the virtual keyboard does NOT resize the viewport (unlike Android).
    // Strategy:
    //   - header    → position:fixed, pinned to top of visualViewport
    //   - input-area (footer) → position:fixed, pinned just above the keyboard
    //   - chat-box  → position:fixed between header and footer, stays scrollable
    var isIOS = (/iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream)
             || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var appContainer       = document.querySelector('.app-container');
    var iosHeader          = document.querySelector('.header');
    var iosFooter          = document.querySelector('.input-area');
    var iosBlurSuppressed  = false; // true while we're about to refocus after send

    let lastViewportHeight = window.visualViewport ? window.visualViewport.height : window.innerHeight;
    let isKeyboardOpen = false;
    let keyboardOpening = false;
    let wasNearBottomOnFocus = true;
    let keyboardOpenTimer = null;

    function handleKeyboardResize(currentHeight) {
      if (window.scrollY !== 0) window.scrollTo(0, 0);
      const diff = lastViewportHeight - currentHeight;

      // Keyboard opening/extending: viewport shrinks by > 60px
      if (diff > 60 || (keyboardOpening && diff > 20)) {
        isKeyboardOpen = true;
        keyboardOpening = false;
        if (wasNearBottomOnFocus && chatBox) {
          chatBox.scrollTop = chatBox.scrollHeight;
        }
        if (keyboardOpenTimer) clearTimeout(keyboardOpenTimer);
        keyboardOpenTimer = setTimeout(function() {
          if (isKeyboardOpen && wasNearBottomOnFocus && chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
          }
        }, 200);
      } else if (diff < -60) {
        // Keyboard closing/retracting: viewport expands
        isKeyboardOpen = false;
        keyboardOpening = false;
        if (keyboardOpenTimer) clearTimeout(keyboardOpenTimer);
      }

      lastViewportHeight = currentHeight;
    }

    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', function() {
        handleKeyboardResize(window.visualViewport.height);
      });
      window.visualViewport.addEventListener('scroll', function() {
        if (window.scrollY !== 0) window.scrollTo(0, 0);
      });
    }

    window.addEventListener('resize', function() {
      if (!window.visualViewport) {
        handleKeyboardResize(window.innerHeight);
      }
    });

    window.addEventListener('scroll', function() {
      if (window.scrollY !== 0) {
        window.scrollTo(0, 0);
      }
    }, { passive: true });

    messageInput.addEventListener('focus', function () {
      if (window.scrollY !== 0) window.scrollTo(0, 0);
      if (!isKeyboardOpen) {
        keyboardOpening = true;
        wasNearBottomOnFocus = !userScrolledUp || (typeof isAtBottom === 'function' ? isAtBottom(120) : true);
        setTimeout(function() {
          if (keyboardOpening && wasNearBottomOnFocus && chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
          }
        }, 120);
      }
      // When isKeyboardOpen is already true, do not touch scroll so the chat UI stays steady!
    });

    messageInput.addEventListener('blur', function () {
      keyboardOpening = false;
      isKeyboardOpen = false;
      if (keyboardOpenTimer) clearTimeout(keyboardOpenTimer);
    });

    // ── Mobile keyboard: keep input-area always above the virtual keyboard ──
    // Android Chrome: handled automatically via interactive-widget=resizes-content in meta tag.
    //   The viewport shrinks, so the flex layout pushes input-area up naturally.
    // iOS Safari: handled above via visualViewport API.
    //

    // Set up mobile layout immediately (synchronously), instead of waiting for
    // window 'load' — 'load' only fires after ALL images/resources finish
    // downloading, which can take a noticeable moment on mobile. Waiting that
    // long meant the sidebar sat in its default (closed) state and then
    // visibly slid open once 'load' finally fired. The sidebar already starts
    // with the "no-anim" class in its HTML markup, so this initial pass never
    // animates, no matter how early or late it runs.
    setupMobileLayout();
    // Re-enable the slide transition for subsequent user-triggered toggles
    // (burger button, back button, etc.) once this initial state is committed.
    void sidebar.offsetHeight;
    requestAnimationFrame(function() {
      requestAnimationFrame(function() {
        sidebar.classList.remove('no-anim');
      });
    });

    // Initialize app 
    window.addEventListener('load', function() {
      // Set the name input as readonly
      nameInput.readOnly = true;
      
      // Focus on message input only if a chat is already selected
      if (activeDM) {
        setTimeout(() => {
          messageInput.focus({ preventScroll: true });
        }, 300);
      }
      
      // Start WebSocket client connection
      connectWebSocket();

      // Start the WS-independent @mention notification poll immediately —
      // don't wait for (or depend on) the WebSocket ever connecting. See
      // startNotificationPoll()'s own comment in app-part1.js for why.
      if (typeof startNotificationPoll === 'function') {
        startNotificationPoll();
        // auth_success on WebSocket fetches missed notifications over WS immediately;
        // only fall back to HTTP if WebSocket hasn't connected within 3 seconds.
        setTimeout(function() {
          if (!(ws && ws.readyState === WebSocket.OPEN) && typeof catchUpMissedNotifications === 'function') {
            catchUpMissedNotifications();
          }
        }, 3000);
      }

      // ── Fallback-only sidebar polling (silent when WebSocket is connected) ──
      let sidebarPollInterval = null;
      function startSidebarPoll() {
        const wsAlive = ws && ws.readyState === WebSocket.OPEN;
        if (wsAlive) {
          if (sidebarPollInterval) {
            clearInterval(sidebarPollInterval);
            sidebarPollInterval = null;
          }
          return; // WebSocket pushes all sidebar updates in real time
        }
        if (sidebarPollInterval) return; // Already polling

        sidebarPollInterval = setInterval(function() {
          if (document.hidden) return;
          if (ws && ws.readyState === WebSocket.OPEN) {
            clearInterval(sidebarPollInterval);
            sidebarPollInterval = null;
            return;
          }
          fetchUsers();
          if (isAdminAllChatsView && adminSpyType === 'conversations' && adminSpyTargetUser) {
            fetchAdminConvs('', 0, false, adminSpyTargetUser.account_id);
          }
        }, 15000);
      }
      // Expose so connectWebSocket / ws.onclose / visibilitychange can re-trigger the interval
      window._startSidebarPoll = startSidebarPoll;
      startSidebarPoll();
      fetchUsers();
      if (typeof loadCustomGcs === 'function') loadCustomGcs();
    });
    
    // Handle page visibility change
    document.addEventListener('visibilitychange', function() {
      if (!document.hidden) {
        const wsStayedAlive = Boolean(ws && ws.readyState === WebSocket.OPEN && !window._wsDroppedWhileHidden);
        if (wsStayedAlive) {
          // Socket stayed open the entire time — zero missed events, no HTTP storm needed
          if (activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
            markRead(activeDM);
          }
          return;
        }
        window._wsDroppedWhileHidden = false;

        // 1. Reconnect WebSocket if it dropped while we were away
        if (!ws || ws.readyState === WebSocket.CLOSED || ws.readyState === WebSocket.CLOSING) {
          if (wsReconnectTimer) {
            clearTimeout(wsReconnectTimer);
            wsReconnectTimer = null;
          }
          connectWebSocket();
        }

        // 2. Immediately catch up on any messages missed while hidden (only if not backreading)
        const isBackreading = (gcViewingOlder || userScrolledUp || (typeof isAtBottom === 'function' && !isAtBottom(60)));
        if (isGlobalChat) {
          if (!isBackreading) {
            // Reset the scroll indicator unread count before reloading so the
            // reconcile computes a fresh genuinely-new count from the DOM diff
            // rather than stacking on top of WS-push increments that fired
            // while the tab was hidden / WS was reconnecting.
            hideScrollIndicator(true);
            loadGlobalChat(false);
          }
        } else if (activeDM) {
          const isDmBackreading = (dmViewingOlder || userScrolledUp || (typeof isAtBottom === 'function' && !isAtBottom(60)));
          if (!isDmBackreading) {
            loadChat(false);
            if (typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
              markRead(activeDM);
            }
          }
        } else if (activeAdminConv) {
          if (!adminConvViewingOlder) loadAdminConv(activeAdminConv, false);
        }

        // 3. Also refresh sidebar so unread badges are current
        fetchUsers();
        if (typeof loadCustomGcs === 'function') loadCustomGcs();

        // 3b. Catch up immediately on session validity + own-name changes,
        // since checkSession()/refreshOwnName() now skip ticks while hidden.
        checkSession();
        refreshOwnName();

        // 3c. Catch up on any @mentions missed while the tab was hidden
        // (the WS-independent poll also skips ticks while hidden).
        if (typeof catchUpMissedNotifications === 'function') {
          catchUpMissedNotifications();
        }

        // 4. Resume the fallback poll if WebSocket is still down, or stop it if connected
        if (!ws || ws.readyState !== WebSocket.OPEN) {
          if (typeof startPollingFallback === 'function') startPollingFallback();
        } else {
          if (typeof stopPollingFallback === 'function') stopPollingFallback();
        }

        // 5. Re-evaluate sidebar poll frequency now that we're visible again
        if (typeof window._startSidebarPoll === 'function') window._startSidebarPoll();
      } else {
        // ── Tab became hidden ─────────────────────────────────────────────────
        // Fallback HTTP poll is suspended (each tick guards against document.hidden)
        // — no explicit stop needed since the guard inside each tick is enough.
        // We do nothing here so the interval handle stays valid for when we return.
      }
    });

    // Window focus and interaction listeners to ensure instant markRead when reading
    window.addEventListener('focus', function() {
      if (activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
        markRead(activeDM);
      }
    });

    if (typeof messageInput !== 'undefined' && messageInput) {
      messageInput.addEventListener('focus', function() {
        if (activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
          markRead(activeDM);
        }
      });
    }

    if (typeof chatBox !== 'undefined' && chatBox) {
      chatBox.addEventListener('click', function() {
        if (activeDM && typeof shouldMarkReadNow === 'function' && shouldMarkReadNow()) {
          markRead(activeDM);
        }
      });
    }

    // Clean up WebSocket on page unload.
    // NOTE: 'pagehide' is used instead of 'beforeunload' — an unload/beforeunload
    // listener disqualifies the page from the back/forward cache (bfcache) in
    // Chrome/Firefox/Safari, which was flagged by Lighthouse ("Page prevented
    // back/forward cache restoration"). 'pagehide' fires at the same point for
    // this cleanup purpose but does not block bfcache.
    window.addEventListener('pagehide', function() {
      if (localIsTyping && activeDMAccountId) {
        sendTypingStatus(false);
      }
      if (ws) {
        try { ws.close(1000, 'Page unload'); } catch(e) {}
      }
    });

    // ── bfcache re-validation guard ────────────────────────────────────────
    // This page deliberately uses a cache-control limiter that allows
    // back/forward-cache restoration (see the comment at the top of this
    // file). bfcache restores the DOM exactly as it was WITHOUT re-running
    // any PHP on the server — so navigating back to this tab after logging
    // out of RMS in another tab/step could otherwise redisplay the last
    // authenticated view straight from the browser's cache.
    // event.persisted === true means this load came from bfcache rather
    // than a real network request, so we force a real reload, which goes
    // through the server-side Auth::check() gate at the very top of this
    // file again. The reload — not this listener — is what makes the
    // authentication decision; JS here only forces the real check to run.
    window.addEventListener('pageshow', function(event) {
      if (event.persisted) {
        window.location.reload();
      }
    });


    // ── Session kick / expiry overlay ─────────────────────────────────────
    // Primary path: the server pushes a 'session_kicked' WS event the instant
    // another device logs into this account (see ws.onmessage above) — this
    // fires immediately, no polling needed. checkSession() below is kept only
    // as an HTTP fallback for the window where the WS itself is down.
    let sessionKicked = false;
    function showSessionKickedOverlay(reason) {
      if (sessionKicked || window.sessionKicked) return;
      sessionKicked = true;
      window.sessionKicked = true;

      if (typeof wsReconnectTimer !== 'undefined' && wsReconnectTimer) {
        clearTimeout(wsReconnectTimer);
        wsReconnectTimer = null;
      }
      if (typeof stopPollingFallback === 'function') {
        stopPollingFallback();
      }
      if (ws) {
        ws.onclose = null;
        ws.onerror = null;
        try { ws.close(1000, 'Session ended'); } catch (e) {}
        ws = null;
      }

      // If running inside the floating widget iframe on Main RMS, unload immediately
      // so the hidden/embedded iframe never holds or reconnects a WebSocket.
      if (window.self !== window.top) {
        try { window.location.replace('about:blank'); } catch (e) {}
        return;
      }

      // If the user explicitly logged out of Main RMS, redirect any open Chatify tab
      // immediately to logout.php so the session is torn down right away.
      if (reason === 'logged_out') {
        window.location.replace('logout.php');
        return;
      }

      const isKicked = reason === 'kicked';
      const isDisabled = reason === 'subsystem_disabled';
      const redirectUrl = isDisabled ? '/portal' : 'logout.php';
      const title = isDisabled
        ? 'Chatify is currently disabled'
        : (isKicked ? 'Logged in on another device' : 'Session expired');
      const body = isDisabled
        ? 'The Chatify messaging subsystem has been disabled by an administrator. Returning to the portal.'
        : (isKicked
          ? 'Your account has been logged in on another device or browser. You will be automatically redirected to the login page.'
          : 'Your session has expired. Please log in again.');

      // Dismiss virtual keyboard on Android & iOS before showing overlay.
      // Blurring the active element forces the keyboard to retract immediately.
      if (document.activeElement && typeof document.activeElement.blur === 'function') {
        document.activeElement.blur();
      }
      // iOS Safari extra: move focus to body so keyboard fully collapses
      document.body.focus();

      // Show overlay
      const overlay = document.createElement('div');
      overlay.style.cssText = `
        position:fixed;inset:0;z-index:99999;
        background:rgba(0,0,0,0.72);
        display:flex;align-items:center;justify-content:center;
        font-family:'Inter',sans-serif;
      `;
      overlay.innerHTML = `
        <div style="
          background:var(--bg-secondary,#fff);
          border-radius:14px;padding:32px 28px;
          max-width:320px;width:90%;
          text-align:center;
          box-shadow:0 8px 32px rgba(0,0,0,0.28);
        ">
          <div style="font-size:38px;margin-bottom:12px;">⚠️</div>
          <div style="font-size:16px;font-weight:700;color:var(--text-primary,#050505);margin-bottom:8px;">${title}</div>
          <div style="font-size:13px;color:var(--text-secondary,#65676b);margin-bottom:22px;line-height:1.5;">${body}</div>
          <button onclick="window.location.href='${redirectUrl}'" style="
            background:#1b74e4;color:#fff;border:none;border-radius:8px;
            padding:10px 28px;font-size:14px;font-weight:600;cursor:pointer;
            font-family:'Inter',sans-serif;width:100%;
          ">OK</button>
        </div>
      `;
      document.body.appendChild(overlay);

      // Auto-redirect after 8 seconds — no need to wait for user to tap OK
      setTimeout(() => { window.location.href = redirectUrl; }, 8000);
    }

    let _checkSessionInFlight = false;
    let _lastCheckSessionAt = 0;
    function checkSession() {
      if (sessionKicked) return;
      if (document.hidden) return; // don't poll while tab is in background
      if (_checkSessionInFlight) return;
      if (Date.now() - _lastCheckSessionAt < 8000) return;
      _checkSessionInFlight = true;
      _lastCheckSessionAt = Date.now();
      const xhr = new XMLHttpRequest();
      xhr.open('GET', 'check_session.php', true);
      xhr.onload = function() {
        _checkSessionInFlight = false;
        if (this.status === 200) {
          _lastCheckSessionAt = Date.now();
          try {
            const response = JSON.parse(this.responseText);
            if (!response.valid) {
              showSessionKickedOverlay(response.reason);
            }
          } catch (e) {
            console.error('Error checking session:', e);
          }
        }
      };
      xhr.onerror = xhr.onabort = function() {
        _checkSessionInFlight = false;
      };
      xhr.send();
    }

    // Fallback-only poll: the server pushes 'session_kicked' over WS in real
    // time now, so this just catches the rare case where the WS connection
    // itself is down. Slow interval since it's a safety net, not the primary path.
    setInterval(function() {
      const wsAlive = ws && ws.readyState === WebSocket.OPEN;
      if (!wsAlive) checkSession();
    }, 30000);

    // ── Live-refresh the logged-in user's own name (no page reload needed) ───
    // Primary path: the server pushes a 'name_updated' WS event the instant
    // this account's name changes elsewhere (see ws.onmessage above).
    // refreshOwnName() below is kept only as an HTTP fallback for when the WS
    // connection is down. Applies to every user, not just the Super Admin.
    function applyOwnNameUpdate(newName) {
      if (!newName || newName === wsConfig.name) return; // unchanged

      wsConfig.name = newName;
      if (nameInput) nameInput.value = newName;

      // Push the updated name to the WS server so the typing indicator
      // (which reads from the server-side cached name) stays current.
      if (ws && ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify({ type: 'update_name', name: newName }));
      }
    }

    let _refreshOwnNameInFlight = false;
    let _lastRefreshOwnNameAt = 0;
    function refreshOwnName() {
      if (document.hidden) return; // don't poll while tab is in background
      if (_refreshOwnNameInFlight) return;
      if (Date.now() - _lastRefreshOwnNameAt < 8000) return;
      _refreshOwnNameInFlight = true;
      _lastRefreshOwnNameAt = Date.now();
      fetch('get_current_name.php', { credentials: 'same-origin' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          _refreshOwnNameInFlight = false;
          if (!data || !data.name) return;
          _lastRefreshOwnNameAt = Date.now();
          applyOwnNameUpdate(data.name);
        })
        .catch(function () { _refreshOwnNameInFlight = false; /* silent — keep last known name */ });
    }

    // Fallback-only poll: same reasoning as checkSession above — the WS push
    // is the primary path, this just covers the WS-down window.
    setInterval(function() {
      const wsAlive = ws && ws.readyState === WebSocket.OPEN;
      if (!wsAlive) refreshOwnName();
    }, 30000);

    // =========================================================================
    // Custom Group Chat (GC) Modals & Interactions
    // =========================================================================

    window._gcSelectedMembers = new Map(); // account_id -> { account_id, full_name, avatar_url, is_messify_verified }
    let _gcSearchTimer = null;
    let _addGcSearchTimer = null;

    function updateGcSelectedCountBadge() {
      const badge = document.getElementById('gcSelectedCountBadge');
      const count = window._gcSelectedMembers ? window._gcSelectedMembers.size : 0;
      if (badge) {
        if (count > 0) {
          badge.textContent = count > 99 ? '99+' : String(count);
          badge.style.display = 'inline-block';
        } else {
          badge.style.display = 'none';
        }
      }

      // Update Create button state: disabled (not blue) unless both name and members are present
      const submitBtn = document.getElementById('createCustomGcSubmitBtn');
      const nameInput = document.getElementById('gcNameInput');
      const hasName = nameInput ? Boolean(nameInput.value.trim()) : false;
      const hasMembers = count > 0;
      if (submitBtn) {
        submitBtn.disabled = !(hasName && hasMembers);
      }
    }

    function renderGcSelectedChips() {
      // Selected chips display removed per UI update
    }

    window.openCreateCustomGcModal = function() {
      if (typeof closeCommSettingsModal === 'function') closeCommSettingsModal();
      const modal = document.getElementById('createCustomGcModal');
      if (!modal) return;

      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';

      const nameInput = document.getElementById('gcNameInput');
      if (nameInput) {
        nameInput.value = '';
        setTimeout(() => nameInput.focus(), 80);
      }
      const searchInput = document.getElementById('gcMemberSearchInput');
      if (searchInput) searchInput.value = '';

      const results = document.getElementById('gcMemberSearchResults');
      if (results) results.innerHTML = '';

      window._gcSelectedMembers.clear();
      updateGcSelectedCountBadge();
    };

    window.closeCreateCustomGcModal = function() {
      const modal = document.getElementById('createCustomGcModal');
      if (!modal) return;
      modal.classList.remove('active');
      modal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    };

    // Monitor group name input to toggle Create button state
    const gcNameInput = document.getElementById('gcNameInput');
    if (gcNameInput) {
      gcNameInput.addEventListener('input', updateGcSelectedCountBadge);
    }

    // Search user for Create Custom GC (max 3 results)
    const gcSearchInput = document.getElementById('gcMemberSearchInput');
    if (gcSearchInput) {
      gcSearchInput.addEventListener('input', function() {
        clearTimeout(_gcSearchTimer);
        const q = this.value.trim();
        const resultsEl = document.getElementById('gcMemberSearchResults');
        if (!resultsEl) return;

        if (q === '') {
          resultsEl.innerHTML = '';
          return;
        }

        _gcSearchTimer = setTimeout(() => {
          resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:6px 0;">Searching...</div>';
          fetch('search_users_gc.php?q=' + encodeURIComponent(q) + '&limit=5')
            .then(r => r.json())
            .then(data => {
              const users = (data.users || []).slice(0, 5);
              if (users.length === 0) {
                resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:6px 0;">No users found.</div>';
                return;
              }
              resultsEl.innerHTML = '';
              users.forEach(u => {
                const isSelected = window._gcSelectedMembers.has(u.account_id);
                const row = document.createElement('div');
                row.dataset.accountId = u.account_id;
                row.style.cssText = 'display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid var(--border-color);border-radius:8px;background:var(--bg-secondary);flex-shrink:0;';

                const nameSpan = document.createElement('span');
                nameSpan.style.cssText = 'flex:1;min-width:0;font-size:14px;font-weight:600;color:var(--text-primary);display:flex;align-items:center;gap:6px;';

                const nameTextSpan = document.createElement('span');
                nameTextSpan.style.cssText = 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
                nameTextSpan.textContent = u.full_name;
                nameTextSpan.title = u.full_name;
                nameSpan.appendChild(nameTextSpan);

                if (u.office_code || u.office_name) {
                  const offSpan = document.createElement('span');
                  offSpan.style.cssText = 'font-size:11px;font-weight:700;background:rgba(27,116,228,0.12);color:#1b74e4;padding:1px 6px;border-radius:4px;flex-shrink:0;';
                  offSpan.textContent = u.office_code || u.office_name;
                  offSpan.title = (u.office_code && u.office_name && u.office_code !== u.office_name) ? `${u.office_code} • ${u.office_name}` : (u.office_name || u.office_code);
                  nameSpan.appendChild(offSpan);
                }

                if (u.is_messify_verified) {
                  const b = document.createElement('span');
                  b.className = 'verified-badge';
                  b.style.cssText = 'flex-shrink:0;';
                  b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
                  nameSpan.appendChild(b);
                }

                // Toggle switch
                const label = document.createElement('label');
                label.style.cssText = 'position:relative;display:inline-block;width:40px;height:22px;flex-shrink:0;cursor:pointer;';
                const chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.checked = isSelected;
                chk.style.cssText = 'opacity:0;width:0;height:0;position:absolute;';
                const slider = document.createElement('span');
                slider.className = 'slider-bg';
                slider.style.cssText = `position:absolute;inset:0;border-radius:22px;transition:background 0.2s;background:${chk.checked ? '#1b74e4' : 'var(--border-color)'};`;
                const knob = document.createElement('span');
                knob.className = 'slider-knob';
                knob.style.cssText = `position:absolute;top:3px;left:${chk.checked ? '21px' : '3px'};width:16px;height:16px;border-radius:50%;background:#fff;transition:left 0.2s,background 0.2s;box-shadow:0 1px 3px rgba(0,0,0,0.3);`;
                slider.appendChild(knob);
                label.appendChild(chk);
                label.appendChild(slider);

                chk.addEventListener('change', function() {
                  const checked = this.checked;
                  slider.style.background = checked ? '#1b74e4' : 'var(--border-color)';
                  knob.style.left = checked ? '21px' : '3px';
                  if (checked) {
                    window._gcSelectedMembers.set(u.account_id, u);
                  } else {
                    window._gcSelectedMembers.delete(u.account_id);
                  }
                  updateGcSelectedCountBadge();
                });

                row.appendChild(nameSpan);
                row.appendChild(label);
                resultsEl.appendChild(row);
              });
            })
            .catch(() => {
              resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:6px 0;">Error searching users.</div>';
            });
        }, 300);
      });
    }

    window.submitCreateCustomGc = function() {
      const nameInput = document.getElementById('gcNameInput');
      const groupName = nameInput ? nameInput.value.trim() : '';

      if (groupName === '') {
        alert('Please enter a group chat name.');
        if (nameInput) nameInput.focus();
        return;
      }

      if (groupName.length > 50) {
        alert('Group chat name must be 50 characters or less.');
        if (nameInput) nameInput.focus();
        return;
      }

      if (!window._gcSelectedMembers || window._gcSelectedMembers.size === 0) {
        alert('Please select at least one member to add to the group chat.');
        return;
      }

      const submitBtn = document.getElementById('createCustomGcSubmitBtn');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Creating...';
      }

      const memberIds = Array.from(window._gcSelectedMembers.keys());
      const bodyData = new FormData();
      bodyData.append('name', groupName);
      bodyData.append('member_ids', JSON.stringify(memberIds));

      fetch('create_custom_gc.php', {
        method: 'POST',
        body: bodyData,
      })
        .then(r => r.json())
        .then(data => {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Create';
          }
          if (!data || !data.success) {
            alert(data.error || 'Failed to create group chat.');
            return;
          }

          closeCreateCustomGcModal();

          // Immediately unshift new GC to allUsersData and render at top of sidebar
          const nowTs = Math.floor(Date.now() / 1000);
          const newGc = {
            is_custom_gc: true,
            gc_id: data.group_id,
            conv_id: data.conv_id,
            name: data.name,
            full_name: data.name,
            username: 'gc_' + data.group_id,
            member_count: memberIds.length + 1,
            creator_id: wsConfig.accountId,
            lastMessage: '',
            lastTimestamp: nowTs,
            unreadCount: 0,
            is_newly_added: false,
            is_messify_verified: false,
            avatar_url: 'cspc.webp'
          };
          if (Array.isArray(allUsersData)) {
            const existingIdx = allUsersData.findIndex(u => u.is_custom_gc && Number(u.gc_id) === Number(data.group_id));
            if (existingIdx !== -1) {
              allUsersData.splice(existingIdx, 1);
            }
            allUsersData.unshift(newGc);
            renderSidebarUsers();
          }

          if (typeof loadCustomGcs === 'function') {
            loadCustomGcs();
          }

          // Open the new group chat
          if (typeof selectCustomGc === 'function') {
            selectCustomGc(newGc);
          }
        })
        .catch(err => {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Create';
          }
          alert('Network error while creating group chat.');
        });
    };

    // =========================================================================
    // Add Members to Existing Custom GC Modal (Same look as User Verification)
    // =========================================================================

    window.openAddGcMembersModal = function() {
      if (!window.activeCustomGc) return;
      const myId = (typeof wsConfig !== 'undefined' && wsConfig.accountId) ? Number(wsConfig.accountId) : 0;
      const creatorId = window.activeCustomGc ? Number(window.activeCustomGc.creator_id) : 0;
      const isCreator = (myId > 0 && creatorId > 0 && myId === creatorId);
      const isGcAdmin = isCreator || Boolean(window.activeCustomGcGroupInfo && window.activeCustomGcGroupInfo.is_gc_admin) || (Array.isArray(window.activeCustomGcMembers) && window.activeCustomGcMembers.some(x => Number(x.account_id) === myId && Boolean(x.is_admin || x.is_creator)));
      if (!isGcAdmin) {
        const addBtn = document.getElementById('officeMembersAddUserBtn');
        if (addBtn) addBtn.style.display = 'none';
        return;
      }
      const modal = document.getElementById('addGcMembersModal');
      if (!modal) return;

      const subEl = document.getElementById('addGcModalSubtitle');
      if (subEl) {
        const rawName = window.activeCustomGc.name || 'Group Chat';
        subEl.textContent = rawName.length > 25 ? (rawName.slice(0, 25).trimEnd() + '...') : rawName;
        subEl.title = rawName;
      }

      const searchInput = document.getElementById('addGcSearchInput');
      if (searchInput) {
        searchInput.value = '';
        setTimeout(() => searchInput.focus(), 80);
      }

      const results = document.getElementById('addGcSearchResults');
      if (results) results.innerHTML = '';

      window._addGcSelectedMembers = new Map();
      function updateAddGcSelectedCountBadge() {
        const count = window._addGcSelectedMembers ? window._addGcSelectedMembers.size : 0;
        const addBadge = document.getElementById('addGcSelectedCountBadge');
        if (addBadge) {
          if (count > 0) {
            addBadge.textContent = count > 99 ? '99+' : String(count);
            addBadge.style.display = 'inline-block';
          } else {
            addBadge.style.display = 'none';
          }
        }
        const submitBtn = document.getElementById('addGcMembersSubmitBtn');
        if (submitBtn) {
          submitBtn.disabled = count === 0;
        }
      }
      updateAddGcSelectedCountBadge();
      const addSubmitBtn = document.getElementById('addGcMembersSubmitBtn');
      if (addSubmitBtn) addSubmitBtn.textContent = 'Add';

      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';

      // Fetch fresh members for this specific GC so isAlreadyInGc is always accurate
      const gcId = window.activeCustomGc.gc_id;
      fetch('fetch_custom_gc_members.php?group_id=' + encodeURIComponent(gcId))
        .then(r => r.json())
        .then(data => {
          if (data && data.success) {
            window.activeCustomGcMembers = data.members || [];
          }
        })
        .catch(() => {});
    };

    window.closeAddGcMembersModal = function() {
      const modal = document.getElementById('addGcMembersModal');
      if (!modal) return;
      modal.classList.remove('active');
      modal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';

      // Refresh members modal if open
      if (typeof reloadOfficeMembersList === 'function') {
        reloadOfficeMembersList(false);
      }
      if (typeof loadCustomGcs === 'function') {
        loadCustomGcs();
      }
    };

    window.submitAddGcMembers = function() {
      if (!window.activeCustomGc) return;
      if (!(window._addGcSelectedMembers instanceof Map) || window._addGcSelectedMembers.size === 0) {
        return;
      }

      const submitBtn = document.getElementById('addGcMembersSubmitBtn');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Adding...';
      }

      const groupId = window.activeCustomGc.gc_id;
      const selectedEntries = Array.from(window._addGcSelectedMembers.entries());
      const memberIds = selectedEntries.map(([id]) => id);

      const bodyData = new FormData();
      bodyData.append('group_id', groupId);
      bodyData.append('member_ids', JSON.stringify(memberIds));

      fetch('add_custom_gc_members.php', {
        method: 'POST',
        body: bodyData,
      })
        .then(r => r.json())
        .then(res => {
          if (res && res.success) {
            if (!Array.isArray(window.activeCustomGcMembers)) {
              window.activeCustomGcMembers = [];
            }
            selectedEntries.forEach(([targetId, u]) => {
              if (!window.activeCustomGcMembers.some(m => Number(m.account_id) === Number(targetId))) {
                window.activeCustomGcMembers.push({
                  account_id: u.account_id,
                  full_name: u.full_name,
                  avatar_url: u.avatar_url,
                  is_messify_verified: u.is_messify_verified
                });
              }
            });
            window._addGcSelectedMembers.clear();
            if (typeof reloadOfficeMembersList === 'function') {
              reloadOfficeMembersList(true);
            }
            if (typeof loadGlobalChat === 'function') {
              loadGlobalChat(false, false, true);
            }
            closeAddGcMembersModal();
          } else {
            alert(res?.error || 'Failed to add members.');
            if (submitBtn) {
              submitBtn.disabled = window._addGcSelectedMembers.size === 0;
              submitBtn.textContent = 'Add';
            }
          }
        })
        .catch(() => {
          alert('Network error adding members.');
          if (submitBtn) {
            submitBtn.disabled = window._addGcSelectedMembers.size === 0;
            submitBtn.textContent = 'Add';
          }
        });
    };

    const addGcSearchInput = document.getElementById('addGcSearchInput');
    if (addGcSearchInput) {
      addGcSearchInput.addEventListener('input', function() {
        clearTimeout(_addGcSearchTimer);
        const q = this.value.trim();
        const resultsEl = document.getElementById('addGcSearchResults');
        if (!resultsEl) return;

        if (q === '') {
          resultsEl.innerHTML = '';
          return;
        }

        _addGcSearchTimer = setTimeout(() => {
          resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:6px 0;">Searching...</div>';
          const gcId = window.activeCustomGc ? window.activeCustomGc.gc_id : 0;
          fetch('search_users_gc.php?q=' + encodeURIComponent(q) + (gcId ? '&group_id=' + encodeURIComponent(gcId) : '') + '&limit=5')
            .then(r => r.json())
            .then(data => {
              const currentMembers = Array.isArray(window.activeCustomGcMembers) ? window.activeCustomGcMembers : [];
              const rawUsers = data.users || [];
              const availableUsers = rawUsers.filter(u => !currentMembers.some(m => Number(m.account_id) === Number(u.account_id)));
              const users = availableUsers.slice(0, 5); // tig-5 users lang
              if (users.length === 0) {
                resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:6px 0;">No users found.</div>';
                return;
              }

              resultsEl.innerHTML = '';

              users.forEach(u => {
                const isAlreadyInGc = false;
                const row = document.createElement('div');
                row.dataset.accountId = u.account_id;
                row.style.cssText = 'display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid var(--border-color);border-radius:8px;background:var(--bg-secondary);flex-shrink:0;';

                const nameSpan = document.createElement('span');
                nameSpan.style.cssText = 'flex:1;min-width:0;font-size:14px;font-weight:600;color:var(--text-primary);display:flex;align-items:center;gap:6px;';

                const nameTextSpan = document.createElement('span');
                nameTextSpan.style.cssText = 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
                nameTextSpan.textContent = u.full_name;
                nameTextSpan.title = u.full_name;
                nameSpan.appendChild(nameTextSpan);

                if (u.office_code || u.office_name) {
                  const offSpan = document.createElement('span');
                  offSpan.style.cssText = 'font-size:11px;font-weight:700;background:rgba(27,116,228,0.12);color:#1b74e4;padding:1px 6px;border-radius:4px;flex-shrink:0;';
                  offSpan.textContent = u.office_code || u.office_name;
                  offSpan.title = (u.office_code && u.office_name && u.office_code !== u.office_name) ? `${u.office_code} • ${u.office_name}` : (u.office_name || u.office_code);
                  nameSpan.appendChild(offSpan);
                }

                if (u.is_messify_verified) {
                  const b = document.createElement('span');
                  b.className = 'verified-badge';
                  b.style.cssText = 'flex-shrink:0;';
                  b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="#1b74e4"/><path d="M7 12.5l3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
                  nameSpan.appendChild(b);
                }

                row.appendChild(nameSpan);

                const isCreator = (window.activeCustomGc && Number(window.activeCustomGc.creator_id) === Number(u.account_id));

                const targetId = Number(u.account_id);
                const isSelected = window._addGcSelectedMembers instanceof Map && window._addGcSelectedMembers.has(targetId);

                // Toggle switch
                const label = document.createElement('label');
                label.style.cssText = 'position:relative;display:inline-block;width:40px;height:22px;flex-shrink:0;cursor:pointer;';
                const chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.checked = isSelected;
                if (isCreator) chk.disabled = true;
                chk.style.cssText = 'opacity:0;width:0;height:0;position:absolute;';
                const slider = document.createElement('span');
                slider.className = 'slider-bg';
                slider.style.cssText = `position:absolute;inset:0;border-radius:22px;transition:background 0.2s;background:${chk.checked ? '#1b74e4' : 'var(--border-color)'};`;
                const knob = document.createElement('span');
                knob.className = 'slider-knob';
                knob.style.cssText = `position:absolute;top:3px;left:${chk.checked ? '21px' : '3px'};width:16px;height:16px;border-radius:50%;background:#fff;transition:left 0.2s,background 0.2s;box-shadow:0 1px 3px rgba(0,0,0,0.3);`;
                slider.appendChild(knob);
                label.appendChild(chk);
                label.appendChild(slider);
                row.appendChild(label);

                chk.addEventListener('change', function() {
                  if (!(window._addGcSelectedMembers instanceof Map)) {
                    window._addGcSelectedMembers = new Map();
                  }
                  const checked = this.checked;
                  slider.style.background = checked ? '#1b74e4' : 'var(--border-color)';
                  knob.style.left = checked ? '21px' : '3px';
                  if (checked) {
                    window._addGcSelectedMembers.set(targetId, u);
                  } else {
                    window._addGcSelectedMembers.delete(targetId);
                  }
                  const count = window._addGcSelectedMembers.size;
                  const addBadge = document.getElementById('addGcSelectedCountBadge');
                  if (addBadge) {
                    if (count > 0) {
                      addBadge.textContent = count > 99 ? '99+' : String(count);
                      addBadge.style.display = 'inline-block';
                    } else {
                      addBadge.style.display = 'none';
                    }
                  }
                  const submitBtn = document.getElementById('addGcMembersSubmitBtn');
                  if (submitBtn) {
                    submitBtn.disabled = count === 0;
                  }
                });

                resultsEl.appendChild(row);
              });
            })
            .catch(() => {
              resultsEl.innerHTML = '<div style="font-size:13px;color:var(--text-secondary);padding:6px 0;">Error searching users.</div>';
            });
        }, 300);
      });
    }

    // ── Reset All Verified Badges (Super Admin only) ──────────────────────────
    window.openResetAllBadgesConfirmModal = function() {
      const m = document.getElementById('resetAllBadgesModal');
      if (!m) return;
      m.style.display = 'flex';
      m.classList.add('active');
      m.setAttribute('aria-hidden', 'false');
    };

    window.closeResetAllBadgesConfirmModal = function() {
      const m = document.getElementById('resetAllBadgesModal');
      if (!m) return;
      m.style.display = 'none';
      m.classList.remove('active');
      m.setAttribute('aria-hidden', 'true');
    };

    window.applyAllBadgesResetLocally = function() {
      if (typeof verifiedAccountIds !== 'undefined' && verifiedAccountIds && verifiedAccountIds.clear) {
        verifiedAccountIds.clear();
      }
      if (Array.isArray(window.verifiedAccountIds)) {
        window.verifiedAccountIds = [];
      }
      if (window.verifiedAccountIdsSet && window.verifiedAccountIdsSet.clear) {
        window.verifiedAccountIdsSet.clear();
      }
      if (typeof allUsersData !== 'undefined' && Array.isArray(allUsersData)) {
        allUsersData.forEach(u => {
          if (!u.is_office_gc && !u.is_custom_gc) {
            u.is_messify_verified = false;
          }
        });
      }
      if (Array.isArray(window.currentOfficeMembers)) {
        window.currentOfficeMembers.forEach(m => { m.is_messify_verified = false; });
      }
      if (Array.isArray(window.activeCustomGcMembers)) {
        window.activeCustomGcMembers.forEach(m => { m.is_messify_verified = false; });
      }
      if (window._gcSelectedMembers && typeof window._gcSelectedMembers.forEach === 'function') {
        window._gcSelectedMembers.forEach(m => { m.is_messify_verified = false; });
      }
      if (typeof dmMessageCache !== 'undefined' && dmMessageCache && typeof dmMessageCache.clear === 'function') {
        dmMessageCache.clear();
      }
      if (typeof globalChatCache !== 'undefined') globalChatCache = '';
      if (typeof globalChatPrefetchedData !== 'undefined') globalChatPrefetchedData = null;

      // Remove verified check badges from user messages in the chat box
      document.querySelectorAll('.message-sender .verified-badge').forEach(b => b.remove());

      // Remove verified badges from user items in the sidebar (never remove from #globalChatItem or group chats)
      document.querySelectorAll('.user-item:not(#globalChatItem):not(.office-gc-item):not(.custom-gc-item) .user-name-row .verified-badge').forEach(b => b.remove());

      // Remove verified badges in office members list, custom GC members list, or Create Custom GC search results
      document.querySelectorAll('#officeMembersList .verified-badge, #addGcMembersList .verified-badge, #gcMemberSearchResults .verified-badge').forEach(b => b.remove());

      // Update toggles in search results if the modal is currently open
      const searchResults = document.getElementById('verifySearchResults');
      if (searchResults) {
        searchResults.querySelectorAll('input[type="checkbox"]').forEach(chk => {
          chk.checked = false;
          const slider = chk.parentElement?.querySelector('.slider-bg');
          const knob = chk.parentElement?.querySelector('.slider-knob');
          if (slider) slider.style.background = 'var(--border-color)';
          if (knob) knob.style.left = '3px';
        });
        searchResults.querySelectorAll('.verify-name-span .verified-badge').forEach(b => b.remove());
      }

      if (typeof renderSidebarUsers === 'function') renderSidebarUsers();
      if (typeof applyHeaderAdminBadge === 'function') applyHeaderAdminBadge();
      if (typeof applyAdminBadges === 'function') applyAdminBadges();
    };

    window.confirmResetAllBadges = function() {
      const btn = document.getElementById('confirmResetAllBadgesBtn');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Resetting...';
      }

      fetch('reset_all_verifications.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' }
      })
        .then(r => r.json())
        .then(res => {
          if (btn) {
            btn.disabled = false;
            btn.textContent = 'Reset';
          }
          window.closeResetAllBadgesConfirmModal();
          if (res && res.ok) {
            window.applyAllBadgesResetLocally();
            if (typeof showActionFeedbackToast === 'function') {
              showActionFeedbackToast('All verified badges have been reset.');
            } else if (typeof showToastNotification === 'function') {
              showToastNotification('All verified badges have been reset.');
            }
          } else {
            alert(res?.error || 'Failed to reset badges.');
          }
        })
        .catch(err => {
          if (btn) {
            btn.disabled = false;
            btn.textContent = 'Reset';
          }
          window.closeResetAllBadgesConfirmModal();
          console.error('Reset all badges network error:', err);
        });
    };

    // ── Avatar Name Tooltip (Custom GC, Office GC, and Super Admin Spy Mode) ──
    (function initAvatarNameTooltip() {
      let _avatarTipEl = null;
      let _currentTipAvatar = null;
      let _avatarHoverTimer = null;

      function shouldShowAvatarTooltip() {
        // 1. Super Admin Spy Mode
        if (typeof activeAdminConv !== 'undefined' && activeAdminConv) {
          return true;
        }
        // 2. Custom GC or Office GC
        if (typeof isGlobalChat !== 'undefined' && isGlobalChat) {
          if (window.activeChannel === 'office' || window.activeChannel === 'gc') {
            return true;
          }
          if (window.activeOfficeId || window.activeCustomGcId || window.activeCustomGc) {
            return true;
          }
          return true; // Any group chat view in isGlobalChat
        }
        // Direct message (DM) between 2 users -> do not show
        return false;
      }

      function resolveSenderName(avatarEl) {
        if (!avatarEl) return '';
        const direct = avatarEl.getAttribute('data-sender-name') || avatarEl.dataset?.senderName;
        if (direct && direct.trim()) return direct.trim();

        const container = avatarEl.closest('.message-container');
        if (!container) return '';
        const sId = container.getAttribute('data-sender-id') || container.dataset?.senderId;
        if (!sId) return '';
        const senderNum = Number(sId);

        if (typeof wsConfig !== 'undefined' && senderNum === Number(wsConfig.accountId)) {
          return wsConfig.name || 'You';
        }
        if (typeof allUsersData !== 'undefined' && Array.isArray(allUsersData)) {
          const u = allUsersData.find(x => Number(x.account_id) === senderNum);
          if (u) return u.full_name || u.name || u.username;
        }
        return '';
      }

      function showAvatarTooltip(avatarEl, name) {
        hideAvatarTooltip();
        if (!avatarEl || !name) return;

        const tip = document.createElement('div');
        tip.className = 'avatar-name-tooltip';
        tip.textContent = name;
        document.body.appendChild(tip);
        _avatarTipEl = tip;
        _currentTipAvatar = avatarEl;

        const rect = avatarEl.getBoundingClientRect();
        const top = Math.max(10, rect.top - 6);
        let left = rect.left + rect.width / 2;

        tip.style.top = top + 'px';
        tip.style.left = left + 'px';

        // Force layout then make visible
        tip.offsetHeight;
        tip.classList.add('visible');

        // Keep within viewport horizontally
        const tipRect = tip.getBoundingClientRect();
        const pad = 10;
        if (tipRect.left < pad) {
          tip.style.left = (pad + tipRect.width / 2) + 'px';
        } else if (tipRect.right > window.innerWidth - pad) {
          tip.style.left = (window.innerWidth - pad - tipRect.width / 2) + 'px';
        }
      }

      function hideAvatarTooltip() {
        if (_avatarHoverTimer) {
          clearTimeout(_avatarHoverTimer);
          _avatarHoverTimer = null;
        }
        if (_avatarTipEl) {
          _avatarTipEl.remove();
          _avatarTipEl = null;
          _currentTipAvatar = null;
        }
      }

      // Desktop Hover: 350ms delay
      document.addEventListener('mouseover', function(e) {
        const avatar = e.target.closest('.message-avatar');
        if (!avatar) return;
        if (!shouldShowAvatarTooltip()) return;
        const name = resolveSenderName(avatar);
        if (!name) return;
        clearTimeout(_avatarHoverTimer);
        _avatarHoverTimer = setTimeout(() => {
          showAvatarTooltip(avatar, name);
        }, 350);
      });

      document.addEventListener('mouseout', function(e) {
        const avatar = e.target.closest('.message-avatar');
        if (!avatar) return;
        if (e.relatedTarget && avatar.contains(e.relatedTarget)) return;
        hideAvatarTooltip();
      });

      // Mobile Tap / Desktop Click: immediate toggle
      document.addEventListener('click', function(e) {
        const avatar = e.target.closest('.message-avatar');
        if (avatar && shouldShowAvatarTooltip()) {
          const name = resolveSenderName(avatar);
          if (name) {
            if (_currentTipAvatar === avatar) {
              hideAvatarTooltip();
            } else {
              clearTimeout(_avatarHoverTimer);
              showAvatarTooltip(avatar, name);
            }
            return;
          }
        }
        hideAvatarTooltip();
      });

      // Hide tooltip on scroll in chatBox or window
      const chatBox = document.getElementById('chatBox');
      if (chatBox) {
        chatBox.addEventListener('scroll', hideAvatarTooltip, { passive: true });
      }
      window.addEventListener('scroll', hideAvatarTooltip, { passive: true });
    })();

    // ═══════════════════════════════════════════════════════════════════════════
    // BUILT-IN EMOJI MART PICKER & CUSTOM REACTION EMOJIS MODAL
    // Uses locally bundled Emoji Mart (apple-data.js + emoji-mart.js + apple-sheet-64.png)
    // so all emojis render identically across every desktop and mobile device.
    // ═══════════════════════════════════════════════════════════════════════════
    (function() {
      const emojiPickerAnchor = document.getElementById('emojiPickerAnchor');
      const emojiPickerBtn = document.getElementById('emojiPickerBtn');
      const emojiPickerPopover = document.getElementById('emojiPickerPopover');
      const emojiPickerMartHost = document.getElementById('emojiPickerMartHost');
      const msgInput = document.getElementById('messageInput');

      const SPRITESHEET_URL = 'assets/vendor/emoji-mart/apple-sheet-64.png';

      function getEmojiMartTheme() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
      }

      function syncPickerTheme(pickerEl) {
        if (!pickerEl) return;
        const theme = getEmojiMartTheme();
        if (pickerEl.component && typeof pickerEl.component.setState === 'function') {
          try {
            pickerEl.component.setState({ theme: theme });
          } catch (e) {}
        }
        if (pickerEl.shadowRoot) {
          const rootSec = pickerEl.shadowRoot.getElementById('root');
          if (rootSec) rootSec.setAttribute('data-theme', theme);
        }
        applyPickerCustomStyles(pickerEl);
      }

      function applyPickerCustomStyles(pickerEl) {
        if (!pickerEl) return;
        function inject() {
          const sr = pickerEl.shadowRoot;
          if (!sr) return false;
          let customStyle = sr.getElementById('chatify-custom-em-styles');
          if (!customStyle) {
            customStyle = document.createElement('style');
            customStyle.id = 'chatify-custom-em-styles';
            sr.appendChild(customStyle);
          }
          customStyle.textContent = `
            #root {
              --sidebar-width: 0px !important;
            }
            #nav {
              padding: 8px 14px 6px 14px !important;
              display: block !important;
              box-sizing: border-box !important;
              border-bottom: 1px solid var(--em-color-border, rgba(0, 0, 0, 0.08)) !important;
            }
            #nav > .relative {
              display: flex !important;
              align-items: center !important;
              justify-content: space-between !important;
              width: 100% !important;
            }
            #nav button {
              flex: 1 !important;
              display: flex !important;
              align-items: center !important;
              justify-content: center !important;
              padding: 6px 0 !important;
              opacity: 0.65 !important;
              transition: opacity 0.15s ease, color 0.15s ease !important;
            }
            #nav button:hover,
            #nav button[aria-selected="true"] {
              opacity: 1 !important;
              color: #1b74e4 !important;
            }
            #nav .bar {
              background-color: #1b74e4 !important;
              height: 2.5px !important;
              border-radius: 2px !important;
            }
            .spacer {
              height: 6px !important;
            }
            .search {
              padding: 0 !important;
              margin: 4px 14px 6px 14px !important;
              box-sizing: border-box !important;
              position: relative !important;
            }
            .search input[type="search"] {
              width: 100% !important;
              height: 34px !important;
              line-height: 34px !important;
              border-radius: 10px !important;
              font-size: 13.5px !important;
              padding: 0 12px 0 34px !important;
              background-color: var(--em-color-border, rgba(0, 0, 0, 0.05)) !important;
              border: 1px solid var(--color-border, rgba(0, 0, 0, 0.1)) !important;
              box-sizing: border-box !important;
              outline: none !important;
              transition: all 0.15s ease !important;
            }
            .search input[type="search"]:focus {
              background-color: rgb(var(--em-rgb-background)) !important;
              border-color: #1b74e4 !important;
              box-shadow: 0 0 0 2px rgba(27, 116, 228, 0.18) !important;
            }
            .search .icon.loupe {
              position: absolute !important;
              left: 10px !important;
              top: 50% !important;
              transform: translateY(-50%) !important;
              pointer-events: none !important;
              width: 15px !important;
              height: 15px !important;
              display: flex !important;
              align-items: center !important;
              justify-content: center !important;
              color: var(--color-b, rgba(0, 0, 0, 0.45)) !important;
              z-index: 3 !important;
            }
            .search .icon.delete {
              position: absolute !important;
              right: 10px !important;
              top: 50% !important;
              transform: translateY(-50%) !important;
              width: 16px !important;
              height: 16px !important;
              display: flex !important;
              align-items: center !important;
              justify-content: center !important;
              color: var(--color-b, rgba(0, 0, 0, 0.45)) !important;
              border: none !important;
              background: transparent !important;
              cursor: pointer !important;
              z-index: 3 !important;
            }
            [data-theme="dark"] .search input[type="search"] {
              background-color: rgba(255, 255, 255, 0.08) !important;
              border-color: rgba(255, 255, 255, 0.12) !important;
              color: #f0f2f5 !important;
            }
            [data-theme="dark"] .search input[type="search"]:focus {
              background-color: rgb(var(--em-rgb-background)) !important;
              border-color: #5ea8ff !important;
              box-shadow: 0 0 0 2px rgba(94, 168, 255, 0.25) !important;
            }
            .scroll {
              padding: 0 !important;
              margin: 0 !important;
              scrollbar-width: thin !important;
              scrollbar-color: var(--em-color-border-over, rgba(120, 120, 120, 0.35)) transparent !important;
              overflow-x: hidden !important;
              overflow-y: auto !important;
            }
            .scroll::-webkit-scrollbar {
              width: 5px !important;
              height: 5px !important;
            }
            .scroll::-webkit-scrollbar-track {
              background: transparent !important;
            }
            .scroll::-webkit-scrollbar-thumb {
              background-color: var(--em-color-border-over, rgba(120, 120, 120, 0.35)) !important;
              border-radius: 4px !important;
              border: none !important;
            }
            .scroll::-webkit-scrollbar-thumb:hover {
              background-color: var(--color-b, rgba(120, 120, 120, 0.6)) !important;
            }
            .category {
              padding: 0 !important;
              margin: 0 !important;
            }
            .category .sticky {
              background-color: rgb(var(--em-rgb-background)) !important;
              padding: 8px 14px 6px 14px !important;
              font-size: 12.5px !important;
              font-weight: 600 !important;
              color: var(--color-b, rgba(0, 0, 0, 0.6)) !important;
              letter-spacing: -0.2px !important;
              opacity: 1 !important;
              backdrop-filter: none !important;
              -webkit-backdrop-filter: none !important;
              border-bottom: 1px solid transparent !important;
            }
            .category .relative {
              width: 100% !important;
              box-sizing: border-box !important;
              padding: 0 !important;
              margin: 0 !important;
            }
            .row[data-index] {
              width: 100% !important;
              left: 0 !important;
              right: 0 !important;
              display: flex !important;
              justify-content: center !important;
              box-sizing: border-box !important;
            }
            .category > div > .flex {
              width: 100% !important;
              display: flex !important;
              justify-content: center !important;
              box-sizing: border-box !important;
            }
            .row button {
              border-radius: 8px !important;
              transition: transform 0.1s ease, background-color 0.1s ease !important;
            }
            .row button:hover {
              transform: scale(1.15) !important;
              z-index: 2 !important;
            }
            .category:last-child {
              padding-bottom: 16px !important;
            }
          `;
          return true;
        }
        if (!inject()) {
          setTimeout(inject, 20);
          setTimeout(inject, 100);
          setTimeout(inject, 300);
        }
      }

      if (window.EmojiMart && typeof window.EmojiMart.init === 'function' && window.CHATIFY_EMOJI_MART_DATA) {
        try {
          window.EmojiMart.init({
            data: window.CHATIFY_EMOJI_MART_DATA,
            set: 'apple'
          });
        } catch (e) {}
      }

      // ── 1. Chat Input Emoji Mart Popover ────────────────────────────────────
      let isPickerOpen = false;
      let chatEmojiMartPicker = null;

      function insertEmojiAtCursor(emoji) {
        if (!msgInput || !emoji) return;
        const start = typeof msgInput.selectionStart === 'number' ? msgInput.selectionStart : msgInput.value.length;
        const end = typeof msgInput.selectionEnd === 'number' ? msgInput.selectionEnd : msgInput.value.length;
        const text = msgInput.value;

        msgInput.value = text.slice(0, start) + emoji + text.slice(end);
        const nextPos = start + emoji.length;

        msgInput.focus({ preventScroll: true });
        try {
          msgInput.setSelectionRange(nextPos, nextPos);
        } catch (e) {}

        msgInput.dispatchEvent(new Event('input', { bubbles: true }));
        if (typeof renderMentionHighlight === 'function') {
          renderMentionHighlight();
        }
      }

      function ensureChatEmojiMartPicker() {
        if (!emojiPickerMartHost || !window.EmojiMart || !window.EmojiMart.Picker) return;
        if (chatEmojiMartPicker) {
          syncPickerTheme(chatEmojiMartPicker);
          return;
        }
        chatEmojiMartPicker = new window.EmojiMart.Picker({
          data: window.CHATIFY_EMOJI_MART_DATA,
          set: 'apple',
          getSpritesheetURL: function() { return SPRITESHEET_URL; },
          previewPosition: 'none',
          skinTonePosition: 'none',
          navPosition: 'top',
          dynamicWidth: true,
          emojiSize: 22,
          emojiButtonSize: 36,
          maxFrequentRows: 2,
          theme: getEmojiMartTheme(),
          onEmojiSelect: function(emojiObj) {
            if (emojiObj && emojiObj.native) {
              insertEmojiAtCursor(emojiObj.native);
            }
          }
        });
        emojiPickerMartHost.textContent = '';
        emojiPickerMartHost.appendChild(chatEmojiMartPicker);
        applyPickerCustomStyles(chatEmojiMartPicker);
      }

      function openEmojiPicker() {
        if (!emojiPickerBtn || !emojiPickerPopover || isPickerOpen) return;
        isPickerOpen = true;
        emojiPickerPopover.classList.add('open');
        emojiPickerPopover.setAttribute('aria-hidden', 'false');
        emojiPickerBtn.classList.add('active');
        emojiPickerBtn.setAttribute('aria-expanded', 'true');
        ensureChatEmojiMartPicker();
        if (chatEmojiMartPicker) {
          applyPickerCustomStyles(chatEmojiMartPicker);
        }
      }

      function closeEmojiPicker() {
        if (!isPickerOpen || !emojiPickerPopover || !emojiPickerBtn) return;
        isPickerOpen = false;
        emojiPickerPopover.classList.remove('open');
        emojiPickerPopover.setAttribute('aria-hidden', 'true');
        emojiPickerBtn.classList.remove('active');
        emojiPickerBtn.setAttribute('aria-expanded', 'false');
      }
      window.closeEmojiPicker = closeEmojiPicker;

      if (emojiPickerBtn) {
        emojiPickerBtn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          if (isPickerOpen) {
            closeEmojiPicker();
          } else {
            openEmojiPicker();
          }
        });
      }

      document.addEventListener('mousedown', function(e) {
        if (!isPickerOpen) return;
        const path = typeof e.composedPath === 'function' ? e.composedPath() : [];
        if (emojiPickerAnchor && !emojiPickerAnchor.contains(e.target) && path.indexOf(emojiPickerAnchor) === -1) {
          closeEmojiPicker();
        }
      });

      document.addEventListener('touchstart', function(e) {
        if (!isPickerOpen) return;
        const path = typeof e.composedPath === 'function' ? e.composedPath() : [];
        if (emojiPickerAnchor && !emojiPickerAnchor.contains(e.target) && path.indexOf(emojiPickerAnchor) === -1) {
          closeEmojiPicker();
        }
      }, { passive: true });

      document.addEventListener('keydown', function(e) {
        if (isPickerOpen && e.key === 'Escape') {
          closeEmojiPicker();
        }
      });

      const chatForm = document.getElementById('chatForm');
      if (chatForm) {
        chatForm.addEventListener('submit', function() {
          if (isPickerOpen) closeEmojiPicker();
        });
      }

      // ── 2. Custom Reaction Emojis Modal Controller (Powered by Emoji Mart) ──
      const customReactionModal = document.getElementById('customReactionModal');
      const customReactionSlotsWrap = document.getElementById('customReactionSlots');
      const customReactionPickerHost = document.getElementById('customReactionPickerHost');
      const customReactionStatus = document.getElementById('customReactionStatus');
      const saveCustomReactionBtn = document.getElementById('saveCustomReactionBtn');

      const SYSTEM_DEFAULT_REACTIONS = (Array.isArray(window.defaultReactionEmojis) && window.defaultReactionEmojis.length === 3)
        ? window.defaultReactionEmojis.slice()
        : ['😆', '❤️', '👍'];

      let draftReactionEmojis = (typeof window.getUserReactionEmojis === 'function')
        ? window.getUserReactionEmojis()
        : SYSTEM_DEFAULT_REACTIONS.slice();
      let activeReactionSlot = 0;
      let reactionEmojiMartPicker = null;

      function showCustomReactionStatus(msg, isError) {
        if (!customReactionStatus) return;
        if (!msg) {
          customReactionStatus.style.display = 'none';
          customReactionStatus.textContent = '';
          return;
        }
        customReactionStatus.textContent = msg;
        customReactionStatus.style.color = isError ? '#dc2626' : '#16a34a';
        customReactionStatus.style.display = 'block';
      }

      function renderCustomReactionSlots() {
        if (!customReactionSlotsWrap) return;
        const slotBtns = customReactionSlotsWrap.querySelectorAll('.custom-reaction-slot');
        slotBtns.forEach(function(btn, idx) {
          const em = draftReactionEmojis[idx] || SYSTEM_DEFAULT_REACTIONS[idx] || '👍';
          btn.textContent = '';
          if (typeof window.createEmojiMartNode === 'function') {
            btn.appendChild(window.createEmojiMartNode(em, 30));
          } else {
            btn.textContent = em;
          }
          btn.classList.toggle('active', idx === activeReactionSlot);
        });
      }

      function handleCustomReactionEmojiSelect(rawEmoji) {
        if (!rawEmoji) return;
        const emoji = (rawEmoji === '❤') ? '❤️' : String(rawEmoji);
        const existingIdx = draftReactionEmojis.indexOf(emoji);
        if (existingIdx !== -1 && existingIdx !== activeReactionSlot) {
          draftReactionEmojis[existingIdx] = draftReactionEmojis[activeReactionSlot];
        }
        draftReactionEmojis[activeReactionSlot] = emoji;
        activeReactionSlot = (activeReactionSlot + 1) % 3;
        showCustomReactionStatus('', false);
        renderCustomReactionSlots();
      }

      function ensureReactionEmojiMartPicker() {
        if (!customReactionPickerHost || !window.EmojiMart || !window.EmojiMart.Picker) return;
        if (reactionEmojiMartPicker) {
          syncPickerTheme(reactionEmojiMartPicker);
          return;
        }
        reactionEmojiMartPicker = new window.EmojiMart.Picker({
          data: window.CHATIFY_EMOJI_MART_DATA,
          set: 'apple',
          getSpritesheetURL: function() { return SPRITESHEET_URL; },
          previewPosition: 'none',
          skinTonePosition: 'none',
          navPosition: 'top',
          dynamicWidth: true,
          emojiSize: 22,
          emojiButtonSize: 36,
          maxFrequentRows: 2,
          theme: getEmojiMartTheme(),
          onEmojiSelect: function(emojiObj) {
            if (emojiObj && emojiObj.native) {
              handleCustomReactionEmojiSelect(emojiObj.native);
            }
          }
        });
        customReactionPickerHost.textContent = '';
        customReactionPickerHost.appendChild(reactionEmojiMartPicker);
        applyPickerCustomStyles(reactionEmojiMartPicker);
      }

      window.openCustomReactionModalFromSettings = function() {
        if (typeof closeCommSettingsModal === 'function') {
          closeCommSettingsModal();
        }
        if (!customReactionModal) return;

        const currentSaved = (typeof window.getUserReactionEmojis === 'function')
          ? window.getUserReactionEmojis()
          : SYSTEM_DEFAULT_REACTIONS.slice();
        draftReactionEmojis = (Array.isArray(currentSaved) && currentSaved.length === 3)
          ? currentSaved.slice()
          : SYSTEM_DEFAULT_REACTIONS.slice();
        activeReactionSlot = 0;

        showCustomReactionStatus('', false);
        renderCustomReactionSlots();

        customReactionModal.classList.add('active');
        customReactionModal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        ensureReactionEmojiMartPicker();
        if (reactionEmojiMartPicker) {
          applyPickerCustomStyles(reactionEmojiMartPicker);
        }
      };

      window.closeCustomReactionModal = function() {
        if (!customReactionModal) return;
        customReactionModal.classList.remove('active');
        customReactionModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
      };

      window.resetCustomReactionEmojis = function() {
        draftReactionEmojis = SYSTEM_DEFAULT_REACTIONS.slice();
        activeReactionSlot = 0;
        showCustomReactionStatus('', false);
        renderCustomReactionSlots();
      };

      window.saveCustomReactionEmojis = function() {
        if (!Array.isArray(draftReactionEmojis) || draftReactionEmojis.length !== 3) return;
        if (saveCustomReactionBtn) {
          saveCustomReactionBtn.disabled = true;
          saveCustomReactionBtn.textContent = 'Saving...';
        }
        showCustomReactionStatus('', false);

        fetch('save_reaction_emojis.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ emojis: draftReactionEmojis })
        })
          .then(function(res) { return res.json(); })
          .then(function(data) {
            if (saveCustomReactionBtn) {
              saveCustomReactionBtn.disabled = false;
              saveCustomReactionBtn.textContent = 'Save';
            }
            if (!data || !data.success) {
              showCustomReactionStatus((data && data.error) ? data.error : 'Failed to save reaction emojis.', true);
              return;
            }
            const savedList = (Array.isArray(data.emojis) && data.emojis.length === 3)
              ? data.emojis
              : draftReactionEmojis.slice();
            if (typeof window.updateUserReactionEmojis === 'function') {
              window.updateUserReactionEmojis(savedList);
            }
            window.closeCustomReactionModal();
          })
          .catch(function() {
            if (saveCustomReactionBtn) {
              saveCustomReactionBtn.disabled = false;
              saveCustomReactionBtn.textContent = 'Save';
            }
            showCustomReactionStatus('Network error while saving reaction emojis.', true);
          });
      };

      if (customReactionSlotsWrap) {
        customReactionSlotsWrap.addEventListener('click', function(e) {
          const slotBtn = e.target.closest('.custom-reaction-slot');
          if (!slotBtn) return;
          const idx = Number(slotBtn.getAttribute('data-slot'));
          if (idx >= 0 && idx < 3) {
            activeReactionSlot = idx;
            renderCustomReactionSlots();
          }
        });
      }
    })();
