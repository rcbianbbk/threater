<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// AJAX endpoint inside the same file for bilingual concierge replies
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'concierge_reply') {
    header('Content-Type: application/json; charset=utf-8');

    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        echo json_encode(['reply' => 'Invalid security token. Please refresh the page.']);
        exit;
    }

    $lang = (($_POST['lang'] ?? 'en') === 'ne') ? 'ne' : 'en';
    $msg  = mb_strtolower(trim($_POST['message'] ?? ''), 'UTF-8');

    $reply = '';

    if ($lang === 'ne') {
        if (str_contains($msg, 'book') || str_contains($msg, 'ticket') || str_contains($msg, 'टिकट') || str_contains($msg, 'बुक')) {
            $reply = "टिकट बुक गर्न 'Movies / Showtimes' मा जानुहोस्, मनपर्ने शो र सिट छान्नुहोस्, र भुक्तानी प्रमाण (payment proof) अपलोड गर्नुहोस्।";
        } elseif (str_contains($msg, 'cancel') || str_contains($msg, 'रद्द') || str_contains($msg, 'archive')) {
            $reply = "रद्द गरिएका बुकिङहरू स्वचालित रूपमा Archive बक्समा सुरक्षित रहन्छन्। सहयोगका लागि बुकिङ ID सहित सपोर्टमा सम्पर्क गर्नुहोस्।";
        } elseif (str_contains($msg, 'trailer') || str_contains($msg, 'rating') || str_contains($msg, 'ट्रेलर') || str_contains($msg, 'रेटिङ')) {
            $reply = "प्रत्येक चलचित्र कार्डमा रेटिङ र YouTube ट्रेलर लिंक उपलब्ध छ। ट्रेलर बटन थिचेर भिडियो हेर्न सक्नुहुन्छ।";
        } elseif (str_contains($msg, 'admin') || str_contains($msg, 'login') || str_contains($msg, 'लगइन')) {
            $reply = "एडमिन लगइन पेजबाट लगइन गरी चलचित्र, बुकिङ, ग्राहक खाता र आर्काइभ व्यवस्थापन गर्न सकिन्छ।";
        } else {
            $reply = "नमस्ते! म तपाईंको थिएटर कन्सियरज हुँ। टिकट बुकिङ, शो समय, ट्रेलर, बुकिङ रद्द वा एडमिन पोर्टलबारे नेपाली वा अङ्ग्रेजीमा सोध्न सक्नुहुन्छ।";
        }
    } else {
        if (str_contains($msg, 'book') || str_contains($msg, 'ticket') || str_contains($msg, 'seat')) {
            $reply = "To book tickets, open a movie showtime, select your seats, confirm your details, and upload your payment proof.";
        } elseif (str_contains($msg, 'cancel') || str_contains($msg, 'refund') || str_contains($msg, 'archive')) {
            $reply = "Cancelled bookings are automatically moved to the Archive section for record-keeping. Share your booking ID for support.";
        } elseif (str_contains($msg, 'trailer') || str_contains($msg, 'rating')) {
            $reply = "Each movie listing displays its rating and YouTube trailer link so you can preview the trailer before booking.";
        } elseif (str_contains($msg, 'admin') || str_contains($msg, 'login') || str_contains($msg, 'account')) {
            $reply = "Use the Admin Login portal to manage movies, preorders, customer accounts, and archived bookings.";
        } else {
            $reply = "Hi! I'm your Theater Concierge. Ask me in English or Nepali about ticket booking, showtimes, trailers, cancellations, or admin features.";
        }
    }

    echo json_encode(['reply' => $reply]);
    exit;
}
?>

<style>
  .tc-fab {
    position: fixed;
    right: 22px;
    bottom: 22px;
    z-index: 9999;
    width: 58px;
    height: 58px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.22);
    background: rgba(24, 28, 44, 0.85);
    backdrop-filter: blur(14px);
    color: #fff;
    font-size: 22px;
    cursor: pointer;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.45);
    transition: transform 0.2s ease;
  }
  .tc-fab:hover { transform: scale(1.06); }

  .tc-panel {
    position: fixed;
    right: 22px;
    bottom: 92px;
    z-index: 9999;
    width: 350px;
    max-width: calc(100vw - 32px);
    border-radius: 18px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(17, 20, 34, 0.92);
    backdrop-filter: blur(18px);
    color: #f4f6fb;
    box-shadow: 0 18px 45px rgba(0, 0, 0, 0.55);
    display: none;
    flex-direction: column;
    overflow: hidden;
    font-family: system-ui, -apple-system, sans-serif;
  }
  .tc-panel.open { display: flex; }

  .tc-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 14px;
    background: rgba(255, 255, 255, 0.05);
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
  }
  .tc-title { font-size: 14px; font-weight: 600; }
  .tc-lang-btn {
    padding: 4px 10px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(99, 102, 241, 0.25);
    color: #fff;
    font-size: 12px;
    cursor: pointer;
  }
  .tc-messages {
    padding: 12px;
    height: 250px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 8px;
  }
  .tc-msg {
    padding: 9px 12px;
    border-radius: 12px;
    font-size: 13px;
    line-height: 1.45;
    max-width: 86%;
  }
  .tc-msg.bot {
    align-self: flex-start;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.08);
  }
  .tc-msg.user {
    align-self: flex-end;
    background: rgba(99, 102, 241, 0.45);
  }
  .tc-quick {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 0 12px 10px;
  }
  .tc-chip {
    font-size: 11px;
    padding: 5px 9px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.06);
    color: #e2e8f0;
    cursor: pointer;
  }
  .tc-form {
    display: flex;
    gap: 8px;
    padding: 10px 12px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(0, 0, 0, 0.25);
  }
  .tc-input {
    flex: 1;
    padding: 8px 10px;
    border-radius: 10px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.06);
    color: #fff;
    font-size: 13px;
    outline: none;
  }
  .tc-send {
    padding: 8px 13px;
    border-radius: 10px;
    border: none;
    background: #6366f1;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
  }
</style>

<button type="button" class="tc-fab" id="tcToggle" aria-label="Open Concierge">💬</button>

<div class="tc-panel" id="tcPanel" aria-live="polite">
  <div class="tc-header">
    <span class="tc-title" id="tcHeading">Theater Concierge</span>
    <button type="button" class="tc-lang-btn" id="tcLangBtn">EN / नेपा</button>
  </div>

  <div class="tc-messages" id="tcMessages">
    <div class="tc-msg bot" id="tcWelcome">
      Hi! Ask me about ticket booking, trailers, cancelled bookings, or admin login.
    </div>
  </div>

  <div class="tc-quick" id="tcQuick">
    <button type="button" class="tc-chip" data-q="How to book tickets?">Book Ticket</button>
    <button type="button" class="tc-chip" data-q="Cancelled booking archive?">Archive</button>
    <button type="button" class="tc-chip" data-q="Show trailers and ratings">Trailers</button>
  </div>

  <form class="tc-form" id="tcForm">
    <input type="text" class="tc-input" id="tcInput" placeholder="Type a message..." required />
    <button type="submit" class="tc-send" id="tcSend">Send</button>
  </form>
</div>

<script>
(() => {
  const csrfToken = <?= json_encode($_SESSION['csrf_token']) ?>;
  let lang = 'en';

  const toggleBtn = document.getElementById('tcToggle');
  const panel = document.getElementById('tcPanel');
  const langBtn = document.getElementById('tcLangBtn');
  const heading = document.getElementById('tcHeading');
  const welcome = document.getElementById('tcWelcome');
  const messages = document.getElementById('tcMessages');
  const quick = document.getElementById('tcQuick');
  const form = document.getElementById('tcForm');
  const input = document.getElementById('tcInput');
  const sendBtn = document.getElementById('tcSend');

  toggleBtn.addEventListener('click', () => {
    panel.classList.toggle('open');
    if (panel.classList.contains('open')) input.focus();
  });

  function applyLangUI() {
    if (lang === 'ne') {
      heading.textContent = 'थिएटर कन्सियरज';
      langBtn.textContent = 'नेपाली (EN)';
      welcome.textContent = 'नमस्ते! टिकट बुकिङ, ट्रेलर, रद्द बुकिङ वा एडमिनबारे सोध्नुहोस्।';
      input.placeholder = 'यहाँ लेख्नुहोस्...';
      sendBtn.textContent = 'पठाउनुहोस्';
      quick.innerHTML = `
        <button type="button" class="tc-chip" data-q="टिकट कसरी बुक गर्ने?">टिकट बुकिङ</button>
        <button type="button" class="tc-chip" data-q="रद्द बुकिङ आर्काइभ">आर्काइभ</button>
        <button type="button" class="tc-chip" data-q="ट्रेलर र रेटिङ">ट्रेलर</button>
      `;
    } else {
      heading.textContent = 'Theater Concierge';
      langBtn.textContent = 'EN (नेपा)';
      welcome.textContent = 'Hi! Ask me about ticket booking, trailers, cancelled bookings, or admin login.';
      input.placeholder = 'Type a message...';
      sendBtn.textContent = 'Send';
      quick.innerHTML = `
        <button type="button" class="tc-chip" data-q="How to book tickets?">Book Ticket</button>
        <button type="button" class="tc-chip" data-q="Cancelled booking archive?">Archive</button>
        <button type="button" class="tc-chip" data-q="Show trailers and ratings">Trailers</button>
      `;
    }
    bindChips();
  }

  function appendMsg(text, sender) {
    const div = document.createElement('div');
    div.className = `tc-msg ${sender}`;
    div.textContent = text;
    messages.appendChild(div);
    messages.scrollTop = messages.scrollHeight;
  }

  async function sendMessage(text) {
    const trimmed = text.trim();
    if (!trimmed) return;
    appendMsg(trimmed, 'user');
    input.value = '';

    const body = new URLSearchParams({
      action: 'concierge_reply',
      csrf_token: csrfToken,
      lang: lang,
      message: trimmed
    });

    try {
      const res = await fetch(window.location.href, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      });
      const data = await res.json();
      appendMsg(data.reply || 'No response.', 'bot');
    } catch (err) {
      appendMsg(lang === 'ne' ? 'जडानमा समस्या आयो।' : 'Connection error.', 'bot');
    }
  }

  function bindChips() {
    quick.querySelectorAll('.tc-chip').forEach(btn => {
      btn.addEventListener('click', () => sendMessage(btn.dataset.q));
    });
  }

  langBtn.addEventListener('click', () => {
    lang = (lang === 'en') ? 'ne' : 'en';
    applyLangUI();
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    sendMessage(input.value);
  });

  bindChips();
})();
</script>