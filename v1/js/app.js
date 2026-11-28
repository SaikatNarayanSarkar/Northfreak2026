// Basic app.js for Northfreak

document.addEventListener('DOMContentLoaded', () => {
    // --- NAV TOGGLE (hamburger) - support multiple headers per page ---
    const navToggles = document.querySelectorAll('.nav-toggle');
    navToggles.forEach(toggle => {
        // find the closest navbar and its nav-links inside
        const navbar = toggle.closest('.navbar');
        const nav = navbar ? navbar.querySelector('.nav-links') : document.querySelector('.nav-links');
        if (!nav) return;

        toggle.addEventListener('click', (ev) => {
            ev.stopPropagation();
            const isOpen = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', isOpen);
        });

        // close when clicking a nav link
        nav.querySelectorAll('a').forEach(a => a.addEventListener('click', () => {
            nav.classList.remove('open');
            toggle.setAttribute('aria-expanded', 'false');
        }));

        // close on outside click
        document.addEventListener('click', (e) => {
            if (!nav.contains(e.target) && !toggle.contains(e.target)) {
                nav.classList.remove('open');
                toggle.setAttribute('aria-expanded', 'false');
            }
        });
    });

    /* --- ADMIN LOGIN MODAL & AUTH (client-side) --- */
    const ADMIN_ID = 'northfreak';
    const ADMIN_PW = 'SNS@9733036051';

    function isAdminAuthenticated() {
        return sessionStorage.getItem('isAdmin') === '1';
    }

    function setAdminAuthenticated(val) {
        if (val) sessionStorage.setItem('isAdmin', '1'); else sessionStorage.removeItem('isAdmin');
        // update visible logout links
        document.querySelectorAll('.logout-link').forEach(el => el.style.display = val ? 'inline-block' : 'none');
    }

    function buildAdminModal() {
        if (document.querySelector('.admin-login-overlay')) return;
        const overlay = document.createElement('div');
        overlay.className = 'admin-login-overlay';
        overlay.innerHTML = `
          <div class="admin-login-modal" role="dialog" aria-modal="true" aria-label="Admin login">
            <h3>Admin Login</h3>
            <div class="admin-login-fields">
              <label>Admin ID<input id="adminIdInput" type="text" autocomplete="username" /></label>
              <label>Password<input id="adminPassInput" type="password" autocomplete="current-password" /></label>
            </div>
            <div class="admin-login-actions">
              <button id="adminLoginBtn" class="btn-primary">Login</button>
              <button id="adminCancelBtn" class="btn-secondary">Cancel</button>
            </div>
          </div>`;
        Object.assign(overlay.style, {position:'fixed',inset:0,background:'rgba(0,0,0,0.45)',display:'flex',alignItems:'center',justifyContent:'center',zIndex:9999});
        const modal = overlay.querySelector('.admin-login-modal');
        Object.assign(modal.style, {background:'#fff',padding:'18px',borderRadius:'8px',minWidth:'320px',boxShadow:'0 6px 24px rgba(2,6,23,0.2)'});
        const labels = overlay.querySelectorAll('label'); labels.forEach(l=>{l.style.display='block'; l.style.marginBottom='8px';});
        const inputs = overlay.querySelectorAll('input'); inputs.forEach(i=>{i.style.width='100%'; i.style.padding='8px'; i.style.marginTop='6px';});
        const actions = overlay.querySelector('.admin-login-actions'); actions.style.display='flex'; actions.style.justifyContent='flex-end'; actions.style.gap='8px'; actions.style.marginTop='12px';
        document.body.appendChild(overlay);

        const idIn = document.getElementById('adminIdInput');
        const pwIn = document.getElementById('adminPassInput');
        const loginBtn = document.getElementById('adminLoginBtn');
        const cancelBtn = document.getElementById('adminCancelBtn');

        function close() { overlay.remove(); }

        cancelBtn.addEventListener('click', () => { close(); });
        overlay.addEventListener('click', (ev)=>{ if (ev.target === overlay) close(); });
        overlay.addEventListener('keydown', (ev)=>{ if (ev.key === 'Escape') close(); });

        loginBtn.addEventListener('click', async () => {
          const id = idIn.value.trim();
          const pw = pwIn.value;
          if (id === ADMIN_ID && pw === ADMIN_PW) {
            setAdminAuthenticated(true);
            if (window.showToast) window.showToast('Admin Login Success', 'success');
            close();
            // navigate to the admin page (relative)
            location.href = new URL('/pages/admin.html', location.href).href;
          } else {
            if (window.showToast) window.showToast('You are not Admin', 'error');
            idIn.focus();
          }
        });
      }

    function showAdminLoginModal() {
        buildAdminModal();
        const overlay = document.querySelector('.admin-login-overlay');
        if (!overlay) return;
        const idIn = document.getElementById('adminIdInput');
        const pwIn = document.getElementById('adminPassInput');
        overlay.style.display = 'flex';
        if (idIn) { idIn.value = ''; idIn.focus(); }
        if (pwIn) pwIn.value = '';
    }

    // Intercept admin links (elements with .admin-link) to show the login modal instead of navigation
    document.querySelectorAll('.admin-link').forEach(el => {
        el.addEventListener('click', (ev) => {
            try { ev.preventDefault(); } catch (e){}
            showAdminLoginModal();
        });
    });

    // If some other page requested we show the admin login popup, do it now
    if (sessionStorage.getItem('showAdminLogin') === '1') {
        sessionStorage.removeItem('showAdminLogin');
        // show after short delay so DOM is ready
        setTimeout(() => showAdminLoginModal(), 120);
    }

    // show logout link if server says user is authenticated OR client sessionStorage indicates admin
    (function(){
      fetch(window.location.origin + '/api/check', { credentials: 'same-origin' })
        .then(r => r.json())
        .then(j => {
            if (j && j.isAdmin) {
                document.querySelectorAll('.logout-link').forEach(el => el.style.display = 'inline-block');
                sessionStorage.setItem('isAdmin','1');
            }
        }).catch(() => {
            // fallback to client-side session state
            if (isAdminAuthenticated()) document.querySelectorAll('.logout-link').forEach(el => el.style.display = 'inline-block');
        });
    })();

    // logout link handler - clear client-side session and redirect to guest
    document.querySelectorAll('.logout-link').forEach(el => {
        el.addEventListener('click', (ev) => {
            ev.preventDefault();
            // clear client-side state first
            try { setAdminAuthenticated(false); } catch(e){}
            fetch(window.location.origin + '/api/logout', { method: 'POST', credentials: 'same-origin' })
                .then(() => { window.location.href = new URL('guest.html', location.href).href; })
                .catch(() => { window.location.href = new URL('guest.html', location.href).href; });
        });
    });
    
    // --- PACKAGES TAB FILTER ---
    const tabButtons = document.querySelectorAll('.tab-btn');
    const packageCards = document.querySelectorAll('.package-card');

    tabButtons.forEach(button => {
        button.addEventListener('click', () => {
            // Remove active status from all tabs
            tabButtons.forEach(btn => btn.classList.remove('active'));
            // Add active status to clicked tab
            button.classList.add('active');

            const filterValue = button.getAttribute('data-filter');

            packageCards.forEach(card => {
                if (filterValue === 'all') {
                    card.style.display = 'block';
                } else {
                    if (card.getAttribute('data-category') === filterValue) {
                        card.style.display = 'block';
                    } else {
                        card.style.display = 'none';
                    }
                }
            });
        });
    });

    // --- MOCK SLIDER DOTS INTERACTION ---
    const dots = document.querySelectorAll('.dot');
    const destCards = document.querySelectorAll('.dest-card');

    dots.forEach((dot, index) => {
        dot.addEventListener('click', () => {
            dots.forEach(d => d.classList.remove('active'));
            destCards.forEach(c => c.classList.remove('active-slide'));
            
            dot.classList.add('active');
            if(destCards[index]) {
                destCards[index].classList.add('active-slide');
                // Scroll target slider item smoothly into center view line
                destCards[index].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }
        });
    });

    // Contact form handling moved to page-level script which now persists to IndexedDB (db.js)

    // Global toast helper (reusable across pages)
    function showToast(message, type = 'success', duration = 3500) {
        try {
            let el = document.querySelector('.admin-toast');
            if (!el) {
                el = document.createElement('div');
                el.className = 'admin-toast';
                document.body.appendChild(el);
            }
            el.textContent = message;
            el.classList.remove('success', 'error');
            el.classList.add(type === 'error' ? 'error' : 'success');
            // trigger show
            requestAnimationFrame(() => el.classList.add('show'));
            if (duration > 0) setTimeout(() => {
                el.classList.remove('show');
            }, duration);
        } catch (e) { console.log('Toast error', e); }
    }

    // Global confirm modal that returns a Promise<boolean>
    function showConfirm(message, confirmText = 'Confirm', cancelText = 'Cancel') {
        return new Promise((resolve) => {
            try {
                const overlay = document.createElement('div');
                overlay.className = 'confirm-modal-overlay';
                const modal = document.createElement('div');
                modal.className = 'confirm-modal';
                modal.innerHTML = `<p>${String(message)}</p>`;
                const actions = document.createElement('div');
                actions.className = 'confirm-actions';
                const btnCancel = document.createElement('button');
                btnCancel.className = 'btn-primary';
                btnCancel.textContent = cancelText;
                const btnConfirm = document.createElement('button');
                btnConfirm.className = 'btn-danger';
                btnConfirm.textContent = confirmText;
                actions.appendChild(btnCancel);
                actions.appendChild(btnConfirm);
                modal.appendChild(actions);
                overlay.appendChild(modal);
                document.body.appendChild(overlay);

                function cleanup(result) {
                    overlay.remove();
                    resolve(result);
                }

                btnCancel.addEventListener('click', () => cleanup(false));
                btnConfirm.addEventListener('click', () => cleanup(true));
                // close on outside click
                overlay.addEventListener('click', (ev) => {
                    if (ev.target === overlay) cleanup(false);
                });
            } catch (e) { console.error('confirm error', e); resolve(false); }
        });
    }

    // expose globally
    window.showToast = showToast;
    window.showConfirm = showConfirm;
});