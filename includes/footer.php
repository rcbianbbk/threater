<!-- Main Footer -->
<footer class="main-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-col">
                <div class="brand-logo" style="margin-bottom: 14px;">
                    <i class="fa-solid fa-film" style="color: #e50914;"></i>
                    <span>CINEMA</span> WORLD
                </div>
                <p style="color: var(--text-muted); font-size: 14px; line-height: 1.6; margin-bottom: 20px;">
                    Experience the magic of cinema with cutting-edge 4K laser projection, Dolby Atmos 360° immersive audio, and premium recliner seating.
                </p>
                <div style="display: flex; gap: 12px;">
                    <a href="https://www.facebook.com/rcbian.bbk18" target="_blank" class="btn btn-outline btn-sm" style="width:36px; height:36px; padding:0; display:flex; align-items:center; justify-content:center;" title="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="https://www.instagram.com/rcbian.bbkk/" target="_blank" class="btn btn-outline btn-sm" style="width:36px; height:36px; padding:0; display:flex; align-items:center; justify-content:center;" title="Instagram (Bibek)"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://www.instagram.com/sameerthapa403/" target="_blank" class="btn btn-outline btn-sm" style="width:36px; height:36px; padding:0; display:flex; align-items:center; justify-content:center;" title="Instagram (Sameer)"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://x.com/rcbianbbk" target="_blank" class="btn btn-outline btn-sm" style="width:36px; height:36px; padding:0; display:flex; align-items:center; justify-content:center;" title="Twitter/X"><i class="fa-brands fa-x-twitter"></i></a>
                    <a href="https://www.youtube.com/@yt" target="_blank" class="btn btn-outline btn-sm" style="width:36px; height:36px; padding:0; display:flex; align-items:center; justify-content:center;" title="YouTube"><i class="fa-brands fa-youtube"></i></a>
                    <a href="https://github.com/rcbianbbk" target="_blank" class="btn btn-outline btn-sm" style="width:36px; height:36px; padding:0; display:flex; align-items:center; justify-content:center;" title="GitHub"><i class="fa-brands fa-github"></i></a>
                </div>
            </div>

            <div class="footer-col">
                <h4>Quick Links</h4>
                <ul class="footer-links">
                    <li><a href="index.php"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> Now Showing</a></li>
                    <li><a href="index.php#coming-soon"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> Coming Soon</a></li>
                    <li><a href="my_bookings.php"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> My Tickets</a></li>
                    <li><a href="profile.php"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> Profile Account</a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h4>Experiences</h4>
                <ul class="footer-links">
                    <li><a href="#"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> IMAX 3D Experience</a></li>
                    <li><a href="#"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> Dolby Atmos Hall</a></li>
                    <li><a href="#"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> VIP Recliner Lounge</a></li>
                    <li><a href="#"><i class="fa-solid fa-chevron-right" style="font-size: 11px;"></i> Gourmet Concessions</a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h4>Customer Care</h4>
                <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 8px;">
                    <i class="fa-solid fa-location-dot" style="color: var(--accent); margin-right: 6px;"></i> Durbar Marg, Kathmandu, Nepal
                </p>
                <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 8px;">
                    <i class="fa-solid fa-phone" style="color: var(--accent); margin-right: 6px;"></i> +977 01-4455667 / 9801234567
                </p>
                <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 16px;">
                    <i class="fa-solid fa-envelope" style="color: var(--accent); margin-right: 6px;"></i> support@cinemaworld.com
                </p>
                <span style="display:inline-block; font-size:11px; padding:4px 10px; background:rgba(229,9,20,0.15); color:#ff4d4f; border-radius:20px; border:1px solid rgba(229,9,20,0.3);">
                    <i class="fa-solid fa-ticket"></i> VIP Cinema Box Office
                </span>
            </div>
        </div>

        <div class="footer-bottom" style="text-align: center; margin-top: 30px; border-top: 1px solid rgba(255,255,255,0.05); padding-top: 20px;">
            <p>&copy; <?= date('Y') ?> Cinema World Entertainment Ltd. All rights reserved.</p>
            <p style="font-size: 13px; margin-top: 6px;">
                Designed & Developed with <i class="fa-solid fa-heart" style="color: #e50914;"></i> by 
                <a href="https://www.instagram.com/sameerthapa403/" target="_blank" style="color: var(--accent); text-decoration: none; font-weight: 600;">Sameer Thapa</a> & 
                <a href="https://github.com/rcbianbbk" target="_blank" style="color: var(--accent); text-decoration: none; font-weight: 600;">Bibek Pathak</a>
            </p>
        </div>
    </div>
</footer>

<style>
    #cinemaChatWidget { position:fixed; right:24px; bottom:24px; z-index:2147483647; font-family:inherit; }
    #chatToggleBtn { display:grid; width:60px; height:60px; place-items:center; padding:0; border:2px solid rgba(255,215,0,.4); border-radius:50%; background:linear-gradient(135deg,#e50914,#b20710); box-shadow:0 6px 25px rgba(229,9,20,.55); cursor:pointer; transition:transform .2s,box-shadow .2s; }
    #chatToggleBtn:hover { transform:translateY(-2px); box-shadow:0 9px 28px rgba(229,9,20,.7); }
    #chatToggleBtn svg { width:36px; height:36px; fill:#fff; }
    #chatWindow { position:absolute; right:0; bottom:74px; display:none; width:min(390px,calc(100vw - 32px)); height:min(600px,calc(100dvh - 112px)); min-height:420px; flex-direction:column; overflow:hidden; border:1px solid rgba(245,196,81,.28); border-radius:18px; background:#0b0c10; box-shadow:0 18px 50px rgba(0,0,0,.75); opacity:0; transform:translateY(12px) scale(.98); transition:opacity .2s ease,transform .2s ease; }
    #chatWindow.is-open { display:flex; opacity:1; transform:translateY(0) scale(1); }
    .concierge-header { display:flex; flex:0 0 auto; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid rgba(245,196,81,.22); background:linear-gradient(135deg,#1d1d21,#0c0c0e); }
    .concierge-brand { display:flex; align-items:center; gap:11px; }
    .concierge-brand-icon { display:grid; width:36px; height:36px; place-items:center; border-radius:50%; background:#e50914; color:#fff; box-shadow:0 0 14px rgba(229,9,20,.4); }
    .concierge-brand h2 { margin:0; color:#fff; font-size:14px; font-weight:750; }
    .concierge-brand small { display:block; margin-top:3px; color:#ffd700; font-size:10px; }
    .concierge-close { display:grid; width:34px; height:34px; place-items:center; border:0; border-radius:8px; background:transparent; color:#aaa; font-size:17px; cursor:pointer; }
    .concierge-close:hover { background:rgba(255,255,255,.07); color:#fff; }
    .concierge-header-actions { display:flex; align-items:center; gap:5px; }
    .concierge-clear { padding:7px 9px; border:1px solid rgba(245,196,81,.2); border-radius:8px; background:rgba(245,196,81,.05); color:#e4c56f; font:inherit; font-size:10px; cursor:pointer; }
    .concierge-clear:hover { background:rgba(245,196,81,.12); }
    #chatMessages { display:flex; flex:1 1 auto; flex-direction:column; gap:10px; min-height:0; padding:14px; overflow-y:auto; background:radial-gradient(ellipse at top left,rgba(229,9,20,.055),transparent 55%),#0c0d11; color:#f1f1f1; font-size:12px; }
    .concierge-message { max-width:88%; padding:10px 12px; border-radius:12px; line-height:1.55; overflow-wrap:anywhere; white-space:pre-wrap; }
    .concierge-message time { display:block; margin-top:6px; color:#8790a0; font-size:9px; opacity:.9; }
    .concierge-message.bot { align-self:flex-start; border:1px solid rgba(229,9,20,.24); border-left:3px solid #e50914; border-top-left-radius:4px; background:#1b1d23; color:#e7e7e7; }
    .concierge-message.user { align-self:flex-end; border:1px solid rgba(245,196,81,.22); border-bottom-right-radius:4px; background:linear-gradient(135deg,#72561b,#46350e); color:#fff; box-shadow:0 4px 14px rgba(245,196,81,.1); }
    .concierge-thinking { display:flex; align-items:center; gap:8px; color:#c3c4ca; font-style:italic; }
    .concierge-thinking-dots { display:inline-flex; gap:3px; }
    .concierge-thinking-dots i { width:4px; height:4px; border-radius:50%; background:#ef4444; animation:conciergePulse 1s infinite ease-in-out; }
    .concierge-thinking-dots i:nth-child(2) { animation-delay:.15s; }
    .concierge-thinking-dots i:nth-child(3) { animation-delay:.3s; }
    @keyframes conciergePulse { 0%,60%,100% { opacity:.35; transform:translateY(0); } 30% { opacity:1; transform:translateY(-3px); } }
    .concierge-quick-replies { display:flex; flex:0 0 auto; flex-direction:column; gap:5px; max-height:112px; padding:9px 11px; overflow-y:auto; border-top:1px solid rgba(255,255,255,.06); background:#121317; }
    .concierge-quick-replies button { padding:7px 9px; border:1px solid rgba(229,9,20,.24); border-radius:8px; background:#1b1c21; color:#e9e9eb; font-family:inherit; font-size:10.5px; font-weight:500; line-height:1.35; text-align:left; cursor:pointer; transition:border-color .18s,background .18s; }
    .concierge-quick-replies button:hover { border-color:rgba(229,9,20,.65); background:#25262c; }
    .concierge-quick-replies button:disabled { opacity:.5; cursor:wait; }
    .concierge-input-form { display:flex; flex:0 0 auto; align-items:center; gap:8px; padding:10px 11px; border-top:1px solid rgba(255,255,255,.08); background:#090a0d; }
    .concierge-input-form input { width:100%; min-width:0; min-height:40px; padding:9px 12px; border:1px solid rgba(255,255,255,.12); border-radius:20px; outline:none; background:#17181d; color:#fff; font:inherit; font-size:12px; }
    .concierge-input-form input:focus { border-color:rgba(229,9,20,.7); box-shadow:0 0 0 3px rgba(229,9,20,.1); }
    .concierge-input-form input::placeholder { color:#85858d; }
    .concierge-send { display:grid; width:40px; height:40px; flex:0 0 40px; place-items:center; border:0; border-radius:50%; background:#e50914; color:#fff; cursor:pointer; transition:background .18s,transform .18s; }
    .concierge-send:hover { transform:translateY(-1px); background:#f21a25; }
    .concierge-send:disabled { opacity:.55; cursor:wait; transform:none; }
    @media (max-width:480px) {
        #cinemaChatWidget { right:16px; bottom:16px; }
        #chatWindow { right:-4px; bottom:72px; width:calc(100vw - 24px); height:min(600px,calc(100dvh - 96px)); min-height:390px; }
        .concierge-quick-replies { max-height:150px; }
    }
    @media (prefers-reduced-motion:reduce) {
        #chatToggleBtn, .concierge-quick-replies button, .concierge-send { transition:none; }
        .concierge-thinking-dots i { animation:none; }
    }
</style>

<!-- Cinematic Theater Chat Widget -->
<div id="cinemaChatWidget">
    <button id="chatToggleBtn" type="button" aria-label="Open Cinema AI" aria-expanded="false" aria-controls="chatWindow">
        <svg viewBox="0 0 100 100" aria-hidden="true">
            <circle cx="50" cy="18" r="5"></circle>
            <line x1="50" y1="23" x2="50" y2="33" stroke="#ffffff" stroke-width="4"></line>
            <path d="M 25 38 C 25 35, 75 35, 75 38 C 85 45, 88 65, 75 75 C 65 82, 35 82, 25 75 C 12 65, 15 45, 25 38 Z"></path>
            <path d="M 12 48 C 8 48, 8 62, 12 62 Z" stroke="#ffffff" stroke-width="4" fill="none"></path>
            <path d="M 88 48 C 92 48, 92 62, 88 62 Z" stroke="#ffffff" stroke-width="4" fill="none"></path>
            <path d="M 32 46 C 32 43, 68 43, 68 46 C 72 53, 72 61, 68 68 C 68 71, 32 71, 32 68 C 28 61, 28 53, 32 46 Z" fill="#0c0c0c"></path>
            <circle cx="43" cy="57" r="5" fill="#ffd700"></circle>
            <circle cx="57" cy="57" r="5" fill="#ffd700"></circle>
        </svg>
    </button>

    <section id="chatWindow" aria-label="Cinema AI chat" aria-hidden="true">
        <header class="concierge-header">
            <div class="concierge-brand">
                <span class="concierge-brand-icon"><i class="fa-solid fa-robot" aria-hidden="true"></i></span>
                <div>
                    <h2>Cinema AI</h2>
                    <small><i class="fa-solid fa-circle" aria-hidden="true"></i> Website knowledge assistant</small>
                </div>
            </div>
            <div class="concierge-header-actions">
                <button type="button" class="concierge-clear" id="chatClearBtn">Clear chat</button>
                <button type="button" class="concierge-close" id="chatCloseBtn" aria-label="Close chat"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </header>

        <div id="chatMessages" role="log" aria-live="polite" aria-relevant="additions text">
            <div class="concierge-message bot" data-welcome>🎬 Namaste! I’m Cinema AI. I can answer from current movie listings and booking information.
नमस्ते! म Cinema AI हुँ। हालका फिल्म सूची र बुकिङ जानकारीबाट जवाफ दिन्छु।</div>
        </div>

        <div class="concierge-quick-replies" role="group" aria-label="Quick questions">
            <button type="button" data-question="Which movies are currently available?">🎬 Which movies are currently available?</button>
            <button type="button" data-question="What are today's showtimes?">🕒 What are today's showtimes?</button>
            <button type="button" data-question="How much does a ticket cost?">🎫 How much does a ticket cost?</button>
            <button type="button" data-question="How do I use the payment QR?">💳 How do I use the payment QR?</button>
            <button type="button" data-question="How can I view my booking history?">🎟️ How can I view my booking history?</button>
        </div>

        <form class="concierge-input-form" id="conciergeForm">
            <input id="chatInput" type="text" maxlength="2000" autocomplete="off" placeholder="Ask us anything… / केही सोध्नुहोस्…" aria-label="Chat message">
            <button class="concierge-send" id="chatSendBtn" type="submit" aria-label="Send message"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></button>
        </form>
    </section>
</div>

<script>
(() => {
    const widget = document.getElementById('cinemaChatWidget');
    const chatWindow = document.getElementById('chatWindow');
    const toggleButton = document.getElementById('chatToggleBtn');
    const closeButton = document.getElementById('chatCloseBtn');
    const clearButton = document.getElementById('chatClearBtn');
    const messagesElement = document.getElementById('chatMessages');
    const form = document.getElementById('conciergeForm');
    const input = document.getElementById('chatInput');
    const sendButton = document.getElementById('chatSendBtn');
    const quickReplyButtons = Array.from(document.querySelectorAll('.concierge-quick-replies [data-question]'));
    const conversationHistory = [];
    let waitingForReply = false;
    let closeTimer = null;

    function setChatOpen(open) {
        window.clearTimeout(closeTimer);
        if (open) {
            chatWindow.style.display = 'flex';
            window.requestAnimationFrame(() => chatWindow.classList.add('is-open'));
        } else {
            chatWindow.classList.remove('is-open');
            closeTimer = window.setTimeout(() => { chatWindow.style.display = 'none'; }, 210);
        }
        chatWindow.setAttribute('aria-hidden', String(!open));
        toggleButton.setAttribute('aria-expanded', String(open));
        toggleButton.setAttribute('aria-label', open ? 'Close Cinema AI' : 'Open Cinema AI');
        if (open) input.focus();
    }

    function appendMessage(role, text, extraClass) {
        const bubble = document.createElement('div');
        bubble.className = `concierge-message ${role}${extraClass ? ' ' + extraClass : ''}`;
        bubble.textContent = text;
        if (!extraClass) {
            const time = document.createElement('time');
            time.dateTime = new Date().toISOString();
            time.textContent = new Intl.DateTimeFormat('en-NP', {
                hour: 'numeric',
                minute: '2-digit',
                timeZone: 'Asia/Kathmandu'
            }).format(new Date());
            bubble.appendChild(time);
        }
        messagesElement.appendChild(bubble);
        messagesElement.scrollTop = messagesElement.scrollHeight;
        return bubble;
    }

    function appendTimestamp(element) {
        const time = document.createElement('time');
        time.dateTime = new Date().toISOString();
        time.textContent = new Intl.DateTimeFormat('en-NP', {
            hour: 'numeric',
            minute: '2-digit',
            timeZone: 'Asia/Kathmandu'
        }).format(new Date());
        element.appendChild(time);
    }

    const welcomeMessage = messagesElement.querySelector('[data-welcome]');
    if (welcomeMessage) appendTimestamp(welcomeMessage);

    function setWaiting(waiting) {
        waitingForReply = waiting;
        sendButton.disabled = waiting;
        input.disabled = waiting;
        clearButton.disabled = waiting;
        quickReplyButtons.forEach((button) => { button.disabled = waiting; });
    }

    async function sendMessage(message) {
        const text = message.trim();
        if (!text || waitingForReply) return;

        appendMessage('user', text);
        conversationHistory.push({ role: 'user', content: text });
        if (conversationHistory.length > 20) conversationHistory.splice(0, 2);
        setWaiting(true);

        const typing = appendMessage('bot', 'Thinking... / सोच्दैछ...', 'concierge-thinking');
        const dots = document.createElement('span');
        dots.className = 'concierge-thinking-dots';
        dots.setAttribute('aria-hidden', 'true');
        dots.innerHTML = '<i></i><i></i><i></i>';
        typing.appendChild(dots);
        input.value = '';

        try {
            const response = await fetch('ai_concierge.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ messages: conversationHistory.slice(-20) })
            });
            const data = await response.json();
            if (!response.ok || !data || typeof data.reply !== 'string' || !data.reply.trim()) {
                throw new Error('The concierge returned an invalid response.');
            }
            conversationHistory.push({ role: 'assistant', content: data.reply });
            typing.remove();
            appendMessage('bot', data.reply);
        } catch (error) {
            typing.remove();
            const fallback = 'English: Sorry, I could not reach the concierge just now. Please try again or contact our box office.\nनेपाली: माफ गर्नुहोस्, अहिले कन्सियर्जमा जडान हुन सकेन। फेरि प्रयास गर्नुहोस् वा बक्स अफिसमा सम्पर्क गर्नुहोस्।';
            conversationHistory.push({ role: 'assistant', content: fallback });
            appendMessage('bot', fallback);
        } finally {
            setWaiting(false);
            input.focus();
        }
    }

    toggleButton.addEventListener('click', () => setChatOpen(chatWindow.getAttribute('aria-hidden') === 'true'));
    closeButton.addEventListener('click', () => setChatOpen(false));
    clearButton.addEventListener('click', () => {
        if (waitingForReply) return;
        conversationHistory.length = 0;
        messagesElement.replaceChildren();
        appendMessage('bot', '🎬 Namaste! I’m Cinema AI. I can answer from current movie listings and booking information.\nनमस्ते! म Cinema AI हुँ। हालका फिल्म सूची र बुकिङ जानकारीबाट जवाफ दिन्छु।');
        input.focus();
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const message = input.value;
        sendMessage(message);
    });
    quickReplyButtons.forEach((button) => {
        button.addEventListener('click', () => sendMessage(button.dataset.question || button.textContent));
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && chatWindow.getAttribute('aria-hidden') === 'false') {
            setChatOpen(false);
            toggleButton.focus();
        }
    });
})();
</script>
</body>
</html>