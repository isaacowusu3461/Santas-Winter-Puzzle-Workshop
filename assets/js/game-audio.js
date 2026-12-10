"use strict";

class GameAudio {

    constructor(options = {}) {

        this.storage = options.storage || null;

        this.storageKey = "santa_workshop_audio_preferences";

        this.contextFactory = options.contextFactory || function () {

            const AudioContextClass =
                window.AudioContext ||
                window.webkitAudioContext;

            return AudioContextClass
                ? new AudioContextClass()
                : null;
        };

        this.context = null;

        this.musicGain = null;

        this.effectsGain = null;

        this.musicEnabled = false;

        this.soundEnabled = true;

        this.volume = 0.4;

        this.musicTimer = null;

        this.musicPlaying = false;

        this.noteIndex = 0;

        this.tempo = 90;

        this.musicVoices = new Set();

        this.effectVoices = new Set();

        // Original festive melody.
        this.melody = [
            523.25, 659.25, 783.99, 659.25,
            587.33, 698.46, 880.00, 698.46,
            659.25, 783.99, 987.77, 783.99,
            698.46, 587.33, 523.25, 0
        ];

        this.effects = {

            move: [
                [659.25, 0.08]
            ],

            invalid: [
                [220.00, 0.12]
            ],

            hint: [
                [523.25, 0.10],
                [783.99, 0.10],
                [1046.50, 0.16]
            ],

            undo: [
                [659.25, 0.10],
                [440.00, 0.12]
            ],

            start: [
                [392.00, 0.10],
                [523.25, 0.15]
            ],

            victory: [
                [523.25, 0.15],
                [659.25, 0.15],
                [783.99, 0.15],
                [1046.50, 0.35]
            ]
        };

        this.loadPreferences();
    }

    // Determine the music tempo using elapsed game time.
    getTempo(elapsedMs) {

        if (!Number.isFinite(elapsedMs) || elapsedMs < 0) {

            return 90;
        }

        if (elapsedMs >= 120000) {

            return 135;
        }

        if (elapsedMs >= 60000) {

            return 120;
        }

        if (elapsedMs >= 30000) {

            return 105;
        }

        return 90;
    }

    getIntensity(elapsedMs) {

        const tempo = this.getTempo(elapsedMs);

        const labels = {

            90: "Calm",

            105: "Moderate",

            120: "Energetic",

            135: "High"
        };

        return labels[tempo];
    }

    // Create audio resources only after a user interaction.
    async initialize() {

        try {

            if (!this.context) {

                this.context = this.contextFactory();

                if (!this.context) {

                    return false;
                }

                this.musicGain = this.context.createGain();

                this.effectsGain = this.context.createGain();

                this.musicGain.connect(
                    this.context.destination
                );

                this.effectsGain.connect(
                    this.context.destination
                );

                this.applyVolume();
            }

            if (this.context.state === "suspended") {

                await this.context.resume();
            }

            return this.context.state === "running";

        } catch (error) {

            return false;
        }
    }

    // Update music and sound effect volume.
    applyVolume() {

        if (this.musicGain) {

            this.musicGain.gain.value =
                this.volume * 0.25;
        }

        if (this.effectsGain) {

            this.effectsGain.gain.value =
                this.volume * 0.45;
        }
    }

    setVolume(volume) {

        if (
            typeof volume !== "number" ||
            !Number.isFinite(volume) ||
            volume < 0 ||
            volume > 1
        ) {

            return false;
        }

        this.volume = volume;

        this.applyVolume();

        this.savePreferences();

        return true;
    }

    setMusicEnabled(enabled) {

        if (typeof enabled !== "boolean") {

            return false;
        }

        this.musicEnabled = enabled;

        if (!enabled) {

            this.stopMusic();
        }

        return true;
    }

    setSoundEnabled(enabled) {

        if (typeof enabled !== "boolean") {

            return false;
        }

        this.soundEnabled = enabled;

        if (!enabled) {

            this.stopVoices(this.effectVoices);
        }

        this.savePreferences();

        return true;
    }

    // Create a soft bell-like tone.
    playTone(
        frequency,
        duration,
        destination,
        voices,
        delay = 0
    ) {

        if (
            !this.context ||
            this.context.state !== "running" ||
            frequency <= 0
        ) {

            return false;
        }

        try {

            const oscillator =
                this.context.createOscillator();

            const envelope =
                this.context.createGain();

            const start =
                this.context.currentTime + delay;

            oscillator.type = "sine";

            oscillator.frequency.value = frequency;

            envelope.gain.setValueAtTime(
                0.001,
                start
            );

            envelope.gain.exponentialRampToValueAtTime(
                0.8,
                start + 0.015
            );

            envelope.gain.exponentialRampToValueAtTime(
                0.001,
                start + duration
            );

            oscillator.connect(envelope);

            envelope.connect(destination);

            voices.add(oscillator);

            oscillator.onended = function () {

                voices.delete(oscillator);

                oscillator.disconnect();

                envelope.disconnect();
            };

            oscillator.start(start);

            oscillator.stop(start + duration + 0.02);

            return true;

        } catch (error) {

            return false;
        }
    }

    // Stop all active or scheduled tones in a group.
    stopVoices(voices) {

        for (const oscillator of voices) {

            try {

                oscillator.stop();

            } catch (error) {

                // The oscillator may already have stopped.
            }
        }

        voices.clear();
    }

    // Play the next note of the background melody.
    scheduleMusicNote() {

        if (!this.musicPlaying || !this.musicEnabled) {

            return;
        }

        const beatDuration = 60 / this.tempo;

        const frequency =
            this.melody[this.noteIndex];

        if (frequency > 0) {

            this.playTone(
                frequency,
                beatDuration * 0.75,
                this.musicGain,
                this.musicVoices
            );

            // Add a quiet lower note as the music intensifies.
            if (
                this.tempo >= 120 &&
                this.noteIndex % 2 === 0
            ) {

                this.playTone(
                    frequency / 2,
                    beatDuration * 0.55,
                    this.musicGain,
                    this.musicVoices
                );
            }
        }

        this.noteIndex =
            (this.noteIndex + 1) %
            this.melody.length;

        this.musicTimer = setTimeout(
            () => this.scheduleMusicNote(),
            beatDuration * 1000
        );
    }

    // Start background music after audio has been unlocked.
    startMusic(elapsedMs = 0) {

        if (
            !this.musicEnabled ||
            !this.context ||
            this.context.state !== "running"
        ) {

            return false;
        }

        this.updateIntensity(elapsedMs);

        if (this.musicPlaying) {

            return true;
        }

        this.musicPlaying = true;

        this.noteIndex = 0;

        this.scheduleMusicNote();

        return true;
    }

    stopMusic() {

        this.musicPlaying = false;

        if (this.musicTimer !== null) {

            clearTimeout(this.musicTimer);

            this.musicTimer = null;
        }

        this.stopVoices(this.musicVoices);
    }

    updateIntensity(elapsedMs) {

        this.tempo = this.getTempo(elapsedMs);

        return this.tempo;
    }

    // Check whether a sound effect is supported.
    isValidEffect(name) {

        return Object.prototype.hasOwnProperty.call(
            this.effects,
            name
        );
    }

    playEffect(name) {

        if (
            !this.soundEnabled ||
            !this.isValidEffect(name) ||
            !this.context ||
            this.context.state !== "running"
        ) {

            return false;
        }

        let delay = 0;

        for (const [frequency, duration] of this.effects[name]) {

            this.playTone(
                frequency,
                duration,
                this.effectsGain,
                this.effectVoices,
                delay
            );

            delay += duration;
        }

        return true;
    }

    getPreferences() {

        return {

            soundEnabled: this.soundEnabled,

            volume: this.volume
        };
    }

    // Music is deliberately not restored after a page refresh.
    loadPreferences() {

        if (!this.storage) {

            return false;
        }

        try {

            const saved = this.storage.getItem(
                this.storageKey
            );

            if (!saved) {

                return false;
            }

            const preferences = JSON.parse(saved);

            if (
                preferences &&
                typeof preferences.soundEnabled === "boolean"
            ) {

                this.soundEnabled =
                    preferences.soundEnabled;
            }

            if (
                preferences &&
                typeof preferences.volume === "number" &&
                Number.isFinite(preferences.volume) &&
                preferences.volume >= 0 &&
                preferences.volume <= 1
            ) {

                this.volume = preferences.volume;
            }

            this.musicEnabled = false;

            return true;

        } catch (error) {

            return false;
        }
    }

    savePreferences() {

        if (!this.storage) {

            return false;
        }

        try {

            this.storage.setItem(
                this.storageKey,
                JSON.stringify(this.getPreferences())
            );

            return true;

        } catch (error) {

            return false;
        }
    }

    // Stop audio when leaving the game.
    shutdown() {

        this.stopMusic();

        this.stopVoices(this.effectVoices);

        if (
            this.context &&
            this.context.state === "running"
        ) {

            this.context.suspend().catch(function () {

                // Audio cleanup must not interrupt navigation.
            });
        }
    }
}

if (
    typeof module !== "undefined" &&
    module.exports
) {

    module.exports = GameAudio;
}