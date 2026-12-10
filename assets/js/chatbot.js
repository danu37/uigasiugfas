/**
 * chatbot.js
 * Interaksi Widget AI Chatbot (OpenRouter Free) di Halaman Utama MANAJEMEN
 */

document.addEventListener('DOMContentLoaded', () => {
  const widget = document.getElementById('aiChatbotWidget');
  if (!widget) return;

  const endpoint  = widget.getAttribute('data-endpoint');
  const csrfToken = widget.getAttribute('data-csrf');
  const fabBtn    = document.getElementById('aiChatFab');
  const panel     = document.getElementById('aiChatPanel');
  const closeBtn  = document.getElementById('aiChatClose');
  const clearBtn  = document.getElementById('aiChatClear');
  const bodyEl    = document.getElementById('aiChatMessages');
  const formEl    = document.getElementById('aiChatForm');
  const inputEl   = document.getElementById('aiChatInput');
  const sendBtn   = document.getElementById('aiChatSend');
  const chipsWrap = document.getElementById('aiChatSuggestions');

  let history = [];
  let isSending = false;

  const escapeHtml = (str) =>
    str
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');

  // Markdown ringan yang aman (bold, inline code, newline)
  const formatMessage = (text) => {
    const safe = escapeHtml(text);
    return safe
      .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/`([^`]+)`/g, '<code>$1</code>')
      .replace(/\n/g, '<br>');
  };

  const scrollToBottom = () => {
    bodyEl.scrollTop = bodyEl.scrollHeight;
  };

  const appendMessage = (role, text) => {
    const wrap = document.createElement('div');
    wrap.className = `ai-msg ai-msg-${role}`;

    const bubble = document.createElement('div');
    bubble.className = 'ai-msg-bubble';
    bubble.innerHTML = formatMessage(text);

    wrap.appendChild(bubble);
    bodyEl.appendChild(wrap);
    scrollToBottom();
    return wrap;
  };

  const showTyping = () => {
    const wrap = document.createElement('div');
    wrap.className = 'ai-msg ai-msg-assistant ai-typing-wrap';
    wrap.innerHTML = `
      <div class="ai-msg-bubble ai-typing-bubble" aria-label="AI sedang mengetik">
        <span></span><span></span><span></span>
      </div>
    `;
    bodyEl.appendChild(wrap);
    scrollToBottom();
    return wrap;
  };

  const setOpen = (open) => {
    panel.classList.toggle('open', open);
    fabBtn.classList.toggle('active', open);
    fabBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      setTimeout(() => inputEl.focus(), 180);
    }
  };

  fabBtn.addEventListener('click', () => {
    setOpen(!panel.classList.contains('open'));
  });

  closeBtn.addEventListener('click', () => setOpen(false));

  // Tutup dengan tombol Escape
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && panel.classList.contains('open')) {
      setOpen(false);
    }
  });

  // Bersihkan riwayat obrolan
  clearBtn.addEventListener('click', () => {
    history = [];
    bodyEl.innerHTML = '';
    appendMessage(
      'assistant',
      'Halo! Saya **Asisten AI MANAJEMEN**. Tanyakan apa saja tentang jadwal event, cara daftar, kartu RFID, atau unduh sertifikat PDF.'
    );
    if (chipsWrap) chipsWrap.style.display = 'flex';
  });

  const sendMessage = async (text) => {
    const clean = text.trim();
    if (!clean || isSending) return;

    isSending = true;
    inputEl.value = '';
    inputEl.disabled = true;
    sendBtn.disabled = true;
    if (chipsWrap) chipsWrap.style.display = 'none';

    appendMessage('user', clean);
    const typingEl = showTyping();

    try {
      const res = await fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({
          message: clean,
          history,
        }),
      });

      const data = await res.json();
      typingEl.remove();

      if (data && data.ok && data.reply) {
        appendMessage('assistant', data.reply);
        history.push({ role: 'user', content: clean });
        history.push({ role: 'assistant', content: data.reply });
        if (history.length > 10) {
          history = history.slice(-10);
        }
      } else {
        appendMessage('assistant', 'Maaf, terjadi kendala: ' + (data?.error || 'Tidak dapat memproses pesan.'));
      }
    } catch (_) {
      typingEl.remove();
      appendMessage('assistant', 'Koneksi gagal. Pastikan Apache XAMPP berjalan dan perangkat terhubung ke internet.');
    } finally {
      isSending = false;
      inputEl.disabled = false;
      sendBtn.disabled = false;
      inputEl.focus();
    }
  };

  formEl.addEventListener('submit', (e) => {
    e.preventDefault();
    sendMessage(inputEl.value);
  });

  // Klik tombol pertanyaan cepat
  if (chipsWrap) {
    chipsWrap.querySelectorAll('[data-chat-prompt]').forEach((chip) => {
      chip.addEventListener('click', () => {
        const prompt = chip.getAttribute('data-chat-prompt');
        if (prompt) sendMessage(prompt);
      });
    });
  }
});
