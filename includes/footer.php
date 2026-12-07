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
            <div class="concierge-message bot" data-welcome>Hello! Welcome to Cinema AI. How can I help you with your movie experience today?</div>
        </div>

        <div class="concierge-quick-replies" role="group" aria-label="Quick questions">
            <button type="button" data-question="Which movies are currently available?">🎬 Which movies are currently available?</button>
            <button type="button" data-question="Which movies are popular?">⭐ Which movies are popular?</button>
            <button type="button" data-question="What are today's showtimes?">🕒 What are today's showtimes?</button>
            <button type="button" data-question="How do I book a ticket?">🎟️ How do I book a ticket?</button>
            <button type="button" data-question="How do I use the payment QR?">💳 How do I use the payment QR?</button>
            <button type="button" data-question="Where can I find my tickets?">🎫 Where can I find my tickets?</button>
            <button type="button" data-question="Does this movie have a trailer?">▶️ Does this movie have a trailer?</button>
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