/**
 * 2–3 saniyelik su damlası benzeri bildirim sesi (Web Audio API).
 * Tarayıcı otomatik çalmayı engellerse ilk kullanıcı etkileşiminden sonra çalışır.
 */
(function() {
    var audioContext = null;

    function getContext() {
        if (audioContext) return audioContext;
        try {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (Ctx) audioContext = new Ctx();
        } catch (e) {}
        return audioContext;
    }

    /** Su damlası: kısa tonlar, 2–3 saniye */
    function playDripSound() {
        var ctx = getContext();
        if (!ctx) return;
        try {
            var now = ctx.currentTime;
            var gainNode = ctx.createGain();
            gainNode.connect(ctx.destination);
            gainNode.gain.setValueAtTime(0, now);
            // 5 damla: 0, 0.45, 0.9, 1.35, 1.8 saniye
            var freqs = [720, 640, 560, 500, 440];
            for (var i = 0; i < 5; i++) {
                var osc = ctx.createOscillator();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freqs[i], now);
                osc.frequency.exponentialRampToValueAtTime(freqs[i] * 0.6, now + 0.25);
                osc.connect(gainNode);
                gainNode.gain.setValueAtTime(0, now);
                gainNode.gain.linearRampToValueAtTime(0.18, now + 0.02);
                gainNode.gain.exponentialRampToValueAtTime(0.001, now + 0.28, now + 0.28);
                osc.start(now);
                osc.stop(now + 0.3);
                now += 0.45;
            }
        } catch (e) {}
    }

    window.playNotificationSound = function() {
        var ctx = getContext();
        if (!ctx) return;
        if (ctx.state === 'suspended') {
            ctx.resume().then(function() { playDripSound(); }).catch(function() {});
        } else {
            playDripSound();
        }
    };
})();
