# ARSIP / BACKUP: BANNER & FOOTER HOSTING DISKON.COM

Berkas ini berisi seluruh kode (CSS, HTML, dan JavaScript) yang sebelumnya digunakan untuk merapikan dan menampilkan banner/footer **"Hosting gratis dari Diskon.com"** agar tampil elegan di bagian bawah halaman (hanya muncul saat di-scroll sampai dasar).

Jika di masa mendatang Anda ingin memasangnya kembali ke [`index.html`](./index.html), silakan salin kembali potongan kode berikut ke lokasi asalnya.

---

## 1. Kode CSS (Letakkan di dalam tag `<style>` di bagian `<head>`)

**Lokasi:** Sebelum tag penutup `</style>` di bagian `<head>`.

```css
        /* OVERRIDE TUNTAS ADS.CSS DARI SERVER HOSTING DISKON.COM */
        html body #server-footer-ad,
        html body div#server-footer-ad,
        html body #appHostingFooter #server-footer-ad,
        div#mainContentWrapper #server-footer-ad,
        main#mainScrollArea #server-footer-ad {
            position: static !important;
            inset: auto !important;
            bottom: auto !important;
            left: auto !important;
            right: auto !important;
            top: auto !important;
            width: auto !important;
            height: auto !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 0 !important;
            margin: 0 !important;
            background: transparent !important;
            background-color: transparent !important;
            border: none !important;
            box-shadow: none !important;
            font-size: 11px !important;
            color: #6b7280 !important;
            line-height: 1.5 !important;
            z-index: auto !important;
            float: none !important;
        }

        html body #server-footer-ad a,
        html body #appHostingFooter a {
            color: #177355 !important;
            font-weight: 700 !important;
            text-decoration: underline !important;
            text-underline-offset: 2px !important;
            margin-left: 3px !important;
        }

        html body #server-footer-ad a:hover,
        html body #appHostingFooter a:hover {
            color: #0e3a2e !important;
        }

        /* Container Footer Hosting di Paling Bawah Konten */
        #appHostingFooter,
        .app-hosting-footer {
            width: 100%;
            max-width: 72rem; /* max-w-6xl */
            margin: 2.5rem auto 1rem auto;
            padding: 0 1rem;
            display: block;
            opacity: 0;
            pointer-events: none;
            transform: translateY(12px);
            transition: opacity 0.35s ease, transform 0.35s ease;
        }

        /* Tampil ketika di-scroll sampai bawah konten */
        #appHostingFooter.is-at-bottom,
        .app-hosting-footer.is-at-bottom {
            opacity: 1;
            pointer-events: auto;
            transform: translateY(0);
        }

        .hosting-footer-inner {
            width: 100%;
            padding: 10px 16px;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(20, 92, 70, 0.18);
            border-radius: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            font-size: 11px;
            color: #6b7280;
        }

        .hosting-footer-inner * {
            background: transparent !important;
            font-size: 11px !important;
            line-height: 1.5 !important;
            vertical-align: middle !important;
        }
```

---

## 2. Kode HTML (Letakkan sebelum tag penutup `</main>`)

**Lokasi:** Tepat di atas `</main>` penutup area konten dashboard.

```html
            <!-- Footer Hosting Diskon.com (Hanya muncul saat di-scroll sampai paling bawah konten) -->
            <footer id="appHostingFooter" class="app-hosting-footer">
                <div class="hosting-footer-inner">
                    <div id="server-footer-ad">
                        Hosting gratis dari <a href="https://diskon.com" target="_blank" rel="noopener noreferrer">Diskon.com</a>
                    </div>
                </div>
            </footer>
```

---

## 3. Kode JavaScript (Letakkan sebelum event listener `DOMContentLoaded`)

**Lokasi:** Di bagian bawah script, sebelum `DOMContentLoaded`.

```javascript
            // ==========================================
            // KONTROL SCROLL & RELOKASI BANNER HOSTING DISKON.COM
            // Berada di paling bawah konten dan HANYA muncul saat di-scroll sampai bawah
            // ==========================================
            function checkFooterBottomScroll() {
                const mainArea = document.getElementById('mainScrollArea');
                const footer = document.getElementById('appHostingFooter');
                if (!mainArea || !footer) return;

                // Hitung sisa jarak scroll ke bawah
                const scrollRemaining = mainArea.scrollHeight - mainArea.scrollTop - mainArea.clientHeight;
                const hasScroll = mainArea.scrollHeight > mainArea.clientHeight + 40;

                // Jika halaman pendek (tidak butuh scroll) ATAU sudah di-scroll sampai bawah (toleransi 35px)
                if (!hasScroll || scrollRemaining <= 35) {
                    footer.classList.add('is-at-bottom');
                } else {
                    footer.classList.remove('is-at-bottom');
                }
            }

            function relocateHostingBanner() {
                const footer = document.getElementById('appHostingFooter');
                if (!footer) return false;

                const inner = footer.querySelector('.hosting-footer-inner') || footer;

                // 0. Nonaktifkan stylesheet ads.css dari server hosting agar tidak merusak layout
                const adsCss = document.querySelector('link[href*="ads.css"]');
                if (adsCss && !adsCss.disabled) {
                    adsCss.disabled = true;
                }

                // 1. Cari elemen server-footer-ad atau link diskon.com di luar footer
                const allLinks = Array.from(document.querySelectorAll('a[href*="diskon.com"]'));
                const externalLinks = allLinks.filter(l => !footer.contains(l));

                if (externalLinks.length > 0) {
                    let target = externalLinks[0];
                    while (target.parentElement &&
                        target.parentElement !== document.body &&
                        target.parentElement !== footer &&
                        target.parentElement.id !== 'mainContentWrapper' &&
                        target.parentElement.id !== 'mainScrollArea' &&
                        !['sidebar', 'sidebarNav', 'loginPage'].includes(target.parentElement.id)) {
                        target = target.parentElement;
                    }

                    if (target && target !== footer && !footer.contains(target)) {
                        target.removeAttribute('style');
                        target.style.setProperty('position', 'static', 'important');
                        target.style.setProperty('bottom', 'auto', 'important');
                        target.style.setProperty('left', 'auto', 'important');
                        target.style.setProperty('width', 'auto', 'important');
                        target.style.setProperty('display', 'inline-flex', 'important');
                        target.style.setProperty('background', 'transparent', 'important');
                        target.style.setProperty('border', 'none', 'important');
                        target.style.setProperty('margin', '0 auto', 'important');
                        target.style.setProperty('padding', '0', 'important');

                        inner.innerHTML = '';
                        inner.appendChild(target);

                        // Hapus link/ad duplikat di luar footer jika ada
                        externalLinks.slice(1).forEach(l => {
                            try { l.parentElement ? l.parentElement.removeChild(l) : l.remove(); } catch (e) { }
                        });
                        return true;
                    }
                }

                // 2. Cek jika server menginjeksi teks di luar
                const directChildren = Array.from(document.body.children);
                for (const el of directChildren) {
                    if (['fullPageLoading', 'loginPage', 'sidebar', 'sidebarNav', 'sidebarOverlay', 'mainContentWrapper', 'appHostingFooter'].includes(el.id)) continue;
                    if (['SCRIPT', 'STYLE', 'HEADER', 'MAIN', 'NAV', 'ASIDE'].includes(el.tagName)) continue;
                    if (el.textContent && el.textContent.toLowerCase().includes('hosting gratis')) {
                        el.removeAttribute('style');
                        el.style.setProperty('position', 'static', 'important');
                        el.style.setProperty('display', 'inline-flex', 'important');
                        el.style.setProperty('background', 'transparent', 'important');
                        el.style.setProperty('border', 'none', 'important');
                        inner.innerHTML = '';
                        inner.appendChild(el);
                        return true;
                    }
                }

                return false;
            }

            function setupHostingBanner() {
                relocateHostingBanner();
                const mainArea = document.getElementById('mainScrollArea');
                if (mainArea) {
                    mainArea.addEventListener('scroll', checkFooterBottomScroll, { passive: true });
                }
                window.addEventListener('resize', checkFooterBottomScroll, { passive: true });

                const observer = new MutationObserver(() => {
                    relocateHostingBanner();
                    checkFooterBottomScroll();
                });
                observer.observe(document.body, { childList: true, subtree: true });
                setTimeout(() => observer.disconnect(), 15000);

                setTimeout(checkFooterBottomScroll, 200);
            }
```

---

## 4. Inisialisasi JavaScript (Tambahan pada `DOMContentLoaded`)

Tambahkan pemanggilan `setupHostingBanner();` pada event listener:

```javascript
            document.addEventListener("DOMContentLoaded", function () {
                checkLoginState();
                setupHostingBanner(); // <-- Panggil di sini
            });
            window.addEventListener("load", setupHostingBanner); // <-- Dan di window load
```

