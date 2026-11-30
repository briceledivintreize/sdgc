import { ref } from 'vue';

/**
 * Signal sonore configurable, écran par écran (cahier §7.4, §8.1 ; R103). Le réglage
 * est propre à l'appareil (localStorage). Les navigateurs bloquent la lecture
 * automatique : le son est déverrouillé au premier geste de l'utilisateur.
 * Aucun fichier audio : un bref carillon synthétisé.
 */
export function useAlertSound(storageKey: string) {
    const enabled = ref(localStorage.getItem(storageKey) === '1');
    const unlocked = ref(false);
    let context: AudioContext | null = null;

    function ensureContext(): AudioContext | null {
        if (typeof window.AudioContext !== 'function') return null;
        context ??= new AudioContext();
        if (context.state === 'suspended') void context.resume();
        unlocked.value = context.state === 'running';
        return context;
    }

    const unlock = () => {
        if (enabled.value) ensureContext();
        if (unlocked.value) window.removeEventListener('pointerdown', unlock);
    };
    window.addEventListener('pointerdown', unlock);

    function setEnabled(value: boolean): void {
        enabled.value = value;
        localStorage.setItem(storageKey, value ? '1' : '0');
        // Activer le son est un geste : on en profite pour le déverrouiller et le tester.
        if (value) play();
    }

    function play(): void {
        if (!enabled.value) return;
        const audio = ensureContext();
        if (!audio) return;
        const now = audio.currentTime;
        for (const [i, frequency] of [880, 1320].entries()) {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, now + i * 0.18);
            gain.gain.exponentialRampToValueAtTime(0.3, now + i * 0.18 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.18 + 0.3);
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(now + i * 0.18);
            oscillator.stop(now + i * 0.18 + 0.32);
        }
    }

    function dispose(): void {
        window.removeEventListener('pointerdown', unlock);
        void context?.close();
    }

    return { enabled, unlocked, setEnabled, play, dispose };
}
