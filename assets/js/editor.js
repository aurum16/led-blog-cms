/**
 * Sıfır bağımlılıklı minimal blog editörü.
 * - Görsel düzenleme + HTML kaynak geçişi
 * - Akıllı link modalı (target="_blank", rel="nofollow", rel="sponsored")
 * - Anlık görsel yükleme (CSRF korumalı AJAX)
 * - Otomatik Türkçe slug ve canlı Google SERP önizlemesi
 */
(function () {
    'use strict';

    var cfg = window.BLOG_ADMIN || {};
    var form = document.getElementById('postForm');
    if (!form) return;

    var titleInput = document.getElementById('postTitle');
    var slugInput = document.getElementById('postSlug');
    var excerptInput = document.getElementById('postExcerpt');
    var metaTitleInput = document.getElementById('metaTitle');
    var metaDescInput = document.getElementById('metaDesc');
    var visualEditor = document.getElementById('visualEditor');
    var htmlContent = document.getElementById('htmlContent');
    var toolbar = document.getElementById('editorToolbar');
    var toggleHtmlBtn = document.getElementById('toggleHtmlBtn');

    var serpUrl = document.getElementById('serpUrl');
    var serpTitle = document.getElementById('serpTitle');
    var serpDesc = document.getElementById('serpDesc');
    var metaTitleCount = document.getElementById('metaTitleCount');
    var metaDescCount = document.getElementById('metaDescCount');

    var isHtmlMode = false;
    var savedRange = null;

    function slugifyTr(str) {
        var map = {
            'Ç': 'c', 'ç': 'c', 'Ğ': 'g', 'ğ': 'g',
            'İ': 'i', 'I': 'i', 'ı': 'i', 'Ö': 'o', 'ö': 'o',
            'Ş': 's', 'ş': 's', 'Ü': 'u', 'ü': 'u',
            'Â': 'a', 'â': 'a', 'Î': 'i', 'î': 'i', 'Û': 'u', 'û': 'u'
        };
        var out = String(str || '').replace(/[ÇçĞğİIıÖöŞşÜüÂâÎîÛû]/g, function (ch) {
            return map[ch] || ch;
        });
        return out
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .replace(/-+/g, '-')
            .slice(0, 120);
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function saveSelection() {
        var sel = window.getSelection();
        if (sel && sel.rangeCount > 0) {
            var range = sel.getRangeAt(0);
            if (visualEditor.contains(range.commonAncestorContainer)) {
                savedRange = range.cloneRange();
                return;
            }
        }
        savedRange = null;
    }

    function restoreSelection() {
        visualEditor.focus();
        if (savedRange) {
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(savedRange);
        }
    }

    function insertHtmlAtCursor(html) {
        if (isHtmlMode) {
            var start = htmlContent.selectionStart || htmlContent.value.length;
            var end = htmlContent.selectionEnd || htmlContent.value.length;
            htmlContent.value = htmlContent.value.slice(0, start) + html + htmlContent.value.slice(end);
            htmlContent.focus();
            return;
        }
        restoreSelection();
        if (document.queryCommandSupported && document.queryCommandSupported('insertHTML')) {
            document.execCommand('insertHTML', false, html);
        } else {
            visualEditor.innerHTML += html;
        }
        syncToTextarea();
    }

    function syncToTextarea() {
        if (!isHtmlMode) {
            htmlContent.value = visualEditor.innerHTML.trim();
        }
    }

    // -------------------------------------------------------------------------
    // Otomatik Slug ve Canlı SERP Önizleme
    // -------------------------------------------------------------------------
    function updateSerpPreview() {
        var rawTitle = titleInput.value.trim();
        var rawSlug = slugInput.value.trim() || slugifyTr(rawTitle) || 'yazi-url';
        var mTitle = metaTitleInput.value.trim();
        var mDesc = metaDescInput.value.trim();
        var ex = excerptInput.value.trim();

        var effectiveTitle = mTitle || (rawTitle ? (rawTitle + ' — ' + (cfg.siteTitle || '')) : 'Yazı Başlığı Burada Görünür');
        var plainBody = (visualEditor.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 160);
        var effectiveDesc = mDesc || ex || plainBody || 'Meta açıklama girilmezse yazının ilk cümlelerinden otomatik oluşturulur.';

        serpUrl.textContent = (cfg.sitePostPrefix || '/yazi/') + rawSlug;
        serpTitle.textContent = effectiveTitle;
        serpDesc.textContent = effectiveDesc;

        var tLen = (mTitle || rawTitle).length;
        metaTitleCount.textContent = tLen + ' / 60';
        metaTitleCount.classList.toggle('warn', tLen > 62);

        var dLen = (mDesc || ex).length;
        metaDescCount.textContent = dLen + ' / 160';
        metaDescCount.classList.toggle('warn', dLen > 165);
    }

    titleInput.addEventListener('input', function () {
        if (slugInput.dataset.manual !== '1') {
            slugInput.value = slugifyTr(titleInput.value);
        }
        updateSerpPreview();
    });

    slugInput.addEventListener('input', function () {
        slugInput.dataset.manual = slugInput.value.trim() === '' ? '0' : '1';
        updateSerpPreview();
    });

    metaTitleInput.addEventListener('input', updateSerpPreview);
    metaDescInput.addEventListener('input', updateSerpPreview);
    excerptInput.addEventListener('input', updateSerpPreview);
    visualEditor.addEventListener('input', updateSerpPreview);

    // -------------------------------------------------------------------------
    // Kapak görseli anlık önizleme
    // -------------------------------------------------------------------------
    var coverFile = document.getElementById('coverFile');
    var coverPreviewWrap = document.getElementById('coverPreviewWrap');
    var coverPreviewImg = document.getElementById('coverPreviewImg');
    if (coverFile && coverPreviewWrap && coverPreviewImg) {
        coverFile.addEventListener('change', function () {
            if (coverFile.files && coverFile.files[0]) {
                var reader = new FileReader();
                reader.onload = function (ev) {
                    coverPreviewImg.src = ev.target.result;
                    coverPreviewWrap.classList.remove('hidden');
                };
                reader.readAsDataURL(coverFile.files[0]);
            }
        });
    }

    // -------------------------------------------------------------------------
    // Araç Çubuğu Komutları
    // -------------------------------------------------------------------------
    if (toggleHtmlBtn) {
        toggleHtmlBtn.addEventListener('click', function () {
            if (!isHtmlMode) {
                htmlContent.value = visualEditor.innerHTML.trim();
                visualEditor.classList.add('hidden');
                htmlContent.classList.remove('hidden');
                toggleHtmlBtn.classList.add('active');
                isHtmlMode = true;
            } else {
                visualEditor.innerHTML = htmlContent.value;
                htmlContent.classList.add('hidden');
                visualEditor.classList.remove('hidden');
                toggleHtmlBtn.classList.remove('active');
                isHtmlMode = false;
                updateSerpPreview();
            }
        });
    }

    if (toolbar) {
        toolbar.addEventListener('click', function (ev) {
            var btn = ev.target.closest('button[data-cmd]');
            if (!btn) return;
            var cmd = btn.getAttribute('data-cmd');
            var val = btn.getAttribute('data-val');

            if (cmd === 'link') {
                openLinkModal();
                return;
            }
            if (cmd === 'image') {
                openImageModal();
                return;
            }
            if (cmd === 'callout') {
                saveSelection();
                var selected = window.getSelection ? window.getSelection().toString().trim() : '';
                var body = selected ? escapeHtml(selected) : 'Buraya önemli ipucu veya uyarı notunu yazın.';
                insertHtmlAtCursor('<div class="callout callout-tip"><p><strong>Not:</strong> ' + body + '</p></div><p><br></p>');
                return;
            }
            if (isHtmlMode) {
                return;
            }

            visualEditor.focus();
            if (cmd === 'block') {
                document.execCommand('formatBlock', false, '<' + val + '>');
            } else if (cmd === 'blockquote') {
                document.execCommand('formatBlock', false, '<BLOCKQUOTE>');
            } else {
                document.execCommand(cmd, false, null);
            }
            syncToTextarea();
        });
    }

    // -------------------------------------------------------------------------
    // Akıllı Link Modalı (SEO rel seçenekleriyle)
    // -------------------------------------------------------------------------
    var linkModal = document.getElementById('linkModal');
    var modalLinkText = document.getElementById('modalLinkText');
    var modalLinkUrl = document.getElementById('modalLinkUrl');
    var modalLinkBlank = document.getElementById('modalLinkBlank');
    var modalLinkNofollow = document.getElementById('modalLinkNofollow');
    var modalLinkSponsored = document.getElementById('modalLinkSponsored');
    var linkModalCancel = document.getElementById('linkModalCancel');
    var linkModalInsert = document.getElementById('linkModalInsert');

    function openLinkModal() {
        saveSelection();
        var selText = window.getSelection ? window.getSelection().toString().trim() : '';
        modalLinkText.value = selText;
        modalLinkUrl.value = 'https://';
        modalLinkBlank.checked = true;
        modalLinkNofollow.checked = false;
        modalLinkSponsored.checked = false;
        linkModal.classList.remove('hidden');
        modalLinkUrl.focus();
        modalLinkUrl.select();
    }

    function closeLinkModal() {
        linkModal.classList.add('hidden');
    }

    if (linkModalCancel) linkModalCancel.addEventListener('click', closeLinkModal);
    if (linkModal) {
        linkModal.addEventListener('click', function (ev) {
            if (ev.target === linkModal) closeLinkModal();
        });
    }

    if (linkModalInsert) {
        linkModalInsert.addEventListener('click', function () {
            var url = modalLinkUrl.value.trim();
            if (!url || url === 'https://' || url === 'http://') {
                modalLinkUrl.focus();
                return;
            }
            if (!/^(https?:\/\/|\/|#|mailto:)/i.test(url)) {
                url = 'https://' + url;
            }
            var text = modalLinkText.value.trim() || url;
            var rels = [];
            if (modalLinkNofollow.checked) rels.push('nofollow');
            if (modalLinkSponsored.checked) rels.push('sponsored');
            if (modalLinkBlank.checked) rels.push('noopener');

            var attrs = ' href="' + escapeHtml(url) + '"';
            if (modalLinkBlank.checked) attrs += ' target="_blank"';
            if (rels.length > 0) attrs += ' rel="' + rels.join(' ') + '"';

            closeLinkModal();
            insertHtmlAtCursor('<a' + attrs + '>' + escapeHtml(text) + '</a>');
        });
    }

    // -------------------------------------------------------------------------
    // İçerik İçi Görsel Yükleme Modalı
    // -------------------------------------------------------------------------
    var imageModal = document.getElementById('imageModal');
    var modalImageFile = document.getElementById('modalImageFile');
    var modalImageAlt = document.getElementById('modalImageAlt');
    var modalImageCaption = document.getElementById('modalImageCaption');
    var modalImageError = document.getElementById('modalImageError');
    var imageModalCancel = document.getElementById('imageModalCancel');
    var imageModalUpload = document.getElementById('imageModalUpload');

    function openImageModal() {
        saveSelection();
        modalImageFile.value = '';
        modalImageAlt.value = '';
        modalImageCaption.value = '';
        modalImageError.classList.add('hidden');
        modalImageError.textContent = '';
        imageModal.classList.remove('hidden');
    }

    function closeImageModal() {
        imageModal.classList.add('hidden');
    }

    if (imageModalCancel) imageModalCancel.addEventListener('click', closeImageModal);
    if (imageModal) {
        imageModal.addEventListener('click', function (ev) {
            if (ev.target === imageModal) closeImageModal();
        });
    }

    if (imageModalUpload) {
        imageModalUpload.addEventListener('click', function () {
            if (!modalImageFile.files || !modalImageFile.files[0]) {
                modalImageError.textContent = 'Lütfen yüklenecek bir görsel seçin.';
                modalImageError.classList.remove('hidden');
                return;
            }
            modalImageError.classList.add('hidden');
            imageModalUpload.disabled = true;
            imageModalUpload.textContent = 'Yükleniyor...';

            var fd = new FormData();
            fd.append('_csrf', cfg.csrf || '');
            fd.append('image', modalImageFile.files[0]);

            fetch(cfg.uploadUrl || '?action=upload_image', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    imageModalUpload.disabled = false;
                    imageModalUpload.textContent = 'Yükle ve Ekle';
                    if (!data || !data.ok) {
                        modalImageError.textContent = (data && data.error) ? data.error : 'Görsel yüklenemedi.';
                        modalImageError.classList.remove('hidden');
                        return;
                    }
                    var alt = escapeHtml(modalImageAlt.value.trim());
                    var cap = modalImageCaption.value.trim();
                    var html = '<figure><img src="' + escapeHtml(data.url) + '" alt="' + alt + '" loading="lazy">';
                    if (cap) {
                        html += '<figcaption>' + escapeHtml(cap) + '</figcaption>';
                    }
                    html += '</figure><p><br></p>';
                    closeImageModal();
                    insertHtmlAtCursor(html);
                })
                .catch(function () {
                    imageModalUpload.disabled = false;
                    imageModalUpload.textContent = 'Yükle ve Ekle';
                    modalImageError.textContent = 'Yükleme sırasında bağlantı hatası oluştu.';
                    modalImageError.classList.remove('hidden');
                });
        });
    }

    // Form gönderilmeden önce görsel editör içeriğini textarea'ya aktar
    form.addEventListener('submit', function () {
        syncToTextarea();
    });

    // İlk yüklemede sayaçları güncelle
    updateSerpPreview();
})();
