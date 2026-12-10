"use strict";

const assert = require("node:assert/strict");

const GameAudio = require(
    "../assets/js/game-audio.js"
);

let passed = 0;

let failed = 0;

const tests = [];

function test(name, callback) {

    tests.push({

        name,

        callback
    });
}

// Create temporary storage for preference testing.
function createStorage() {

    const values = new Map();

    return {

        getItem(key) {

            return values.has(key)
                ? values.get(key)
                : null;
        },

        setItem(key, value) {

            values.set(key, String(value));
        }
    };
}

// Mock the browser's audio context for Node.js tests.
function createAudioContext() {

    const context = {

        state: "suspended",

        currentTime: 0,

        destination: {},

        oscillators: [],

        resumeCalls: 0,

        suspendCalls: 0,

        async resume() {

            this.resumeCalls++;

            this.state = "running";
        },

        async suspend() {

            this.suspendCalls++;

            this.state = "suspended";
        },

        createGain() {

            return {

                gain: {

                    value: 0,

                    setValueAtTime() {},

                    exponentialRampToValueAtTime() {}
                },

                connect() {},

                disconnect() {}
            };
        },

        createOscillator() {

            const oscillator = {

                type: "",

                frequency: {

                    value: 0
                },

                started: false,

                stopped: false,

                onended: null,

                connect() {},

                disconnect() {},

                start() {

                    this.started = true;
                },

                stop() {

                    this.stopped = true;
                }
            };

            this.oscillators.push(oscillator);

            return oscillator;
        }
    };

    return context;
}

async function createAudio(options = {}) {

    const context = createAudioContext();

    const audio = new GameAudio({

        ...options,

        contextFactory: () => context
    });

    await audio.initialize();

    return {

        audio,

        context
    };
}

// T1: Audio must not start automatically.
test("T1 - Default audio settings are correct",
    function () {

        const audio = new GameAudio();

        assert.equal(audio.musicEnabled, false);

        assert.equal(audio.soundEnabled, true);

        assert.equal(audio.volume, 0.4);

        assert.equal(audio.context, null);

        assert.equal(audio.musicPlaying, false);
    }
);

// T2: Verify the initial music tempo.
test("T2 - Initial music tempo is calm",
    function () {

        const audio = new GameAudio();

        assert.equal(audio.getTempo(0), 90);

        assert.equal(audio.getTempo(29999), 90);
    }
);

// T3: Verify the first intensity boundary.
test("T3 - Music intensifies after 30 seconds",
    function () {

        const audio = new GameAudio();

        assert.equal(audio.getTempo(30000), 105);

        assert.equal(audio.getTempo(59999), 105);
    }
);

// T4: Verify the second intensity boundary.
test("T4 - Music intensifies after 60 seconds",
    function () {

        const audio = new GameAudio();

        assert.equal(audio.getTempo(60000), 120);

        assert.equal(audio.getTempo(119999), 120);
    }
);

// T5: Verify maximum music intensity.
test("T5 - Music reaches maximum tempo after 120 seconds",
    function () {

        const audio = new GameAudio();

        assert.equal(audio.getTempo(120000), 135);

        assert.equal(audio.getTempo(600000), 135);
    }
);

// T6: Reject invalid elapsed time values.
test("T6 - Invalid elapsed time uses the default tempo",
    function () {

        const audio = new GameAudio();

        for (const value of [
            -1,
            NaN,
            Infinity,
            undefined
        ]) {

            assert.equal(audio.getTempo(value), 90);
        }
    }
);

// T7: Verify music intensity labels.
test("T7 - Music intensity labels are correct",
    function () {

        const audio = new GameAudio();

        assert.equal(audio.getIntensity(0), "Calm");

        assert.equal(
            audio.getIntensity(30000),
            "Moderate"
        );

        assert.equal(
            audio.getIntensity(60000),
            "Energetic"
        );

        assert.equal(
            audio.getIntensity(120000),
            "High"
        );
    }
);

// T8: Verify valid volume settings.
test("T8 - Valid volume settings are accepted",
    function () {

        const audio = new GameAudio();

        for (const volume of [0, 0.25, 0.5, 1]) {

            assert.equal(
                audio.setVolume(volume),
                true
            );

            assert.equal(audio.volume, volume);
        }
    }
);

// T9: Reject invalid volume settings.
test("T9 - Invalid volume settings are rejected",
    function () {

        const audio = new GameAudio();

        for (const volume of [
            -0.1,
            1.1,
            NaN,
            Infinity,
            "0.5",
            null
        ]) {

            assert.equal(
                audio.setVolume(volume),
                false
            );
        }

        assert.equal(audio.volume, 0.4);
    }
);

// T10: Verify supported sound effects.
test("T10 - All required sound effects are supported",
    function () {

        const audio = new GameAudio();

        for (const effect of [
            "move",
            "invalid",
            "hint",
            "undo",
            "start",
            "victory"
        ]) {

            assert.equal(
                audio.isValidEffect(effect),
                true
            );
        }
    }
);

// T11: Reject unsupported sound effects.
test("T11 - Invalid sound effects are rejected",
    function () {

        const audio = new GameAudio();

        assert.equal(
            audio.isValidEffect("unknown"),
            false
        );

        assert.equal(
            audio.isValidEffect("__proto__"),
            false
        );
    }
);

// T12: Audio requires initialization.
test("T12 - Audio cannot play before initialization",
    function () {

        const audio = new GameAudio();

        audio.setMusicEnabled(true);

        assert.equal(audio.startMusic(), false);

        assert.equal(
            audio.playEffect("move"),
            false
        );
    }
);

// T13: Verify audio initialization.
test("T13 - Audio initialization resumes the context",
    async function () {

        const { audio, context } =
            await createAudio();

        assert.equal(context.state, "running");

        assert.equal(context.resumeCalls, 1);

        assert.ok(audio.musicGain);

        assert.ok(audio.effectsGain);
    }
);

// T14: Verify unsupported audio handling.
test("T14 - Unsupported audio does not crash the game",
    async function () {

        const audio = new GameAudio({

            contextFactory: () => null
        });

        assert.equal(
            await audio.initialize(),
            false
        );
    }
);

// T15: Verify audio preference persistence.
test("T15 - Sound and volume preferences persist",
    function () {

        const storage = createStorage();

        const first = new GameAudio({

            storage
        });

        first.setSoundEnabled(false);

        first.setVolume(0.7);

        const second = new GameAudio({

            storage
        });

        assert.equal(second.soundEnabled, false);

        assert.equal(second.volume, 0.7);
    }
);

// T16: Background music must not resume after refresh.
test("T16 - Music remains disabled after recreation",
    function () {

        const storage = createStorage();

        const first = new GameAudio({

            storage
        });

        first.setMusicEnabled(true);

        first.savePreferences();

        const second = new GameAudio({

            storage
        });

        assert.equal(second.musicEnabled, false);
    }
);

// T17: Corrupted preferences must not crash audio.
test("T17 - Corrupted audio preferences are handled safely",
    function () {

        const storage = createStorage();

        storage.setItem(
            "santa_workshop_audio_preferences",
            "{invalid-json"
        );

        const audio = new GameAudio({

            storage
        });

        assert.equal(audio.volume, 0.4);

        assert.equal(audio.soundEnabled, true);

        assert.equal(audio.musicEnabled, false);
    }
);

// T18: Storage failures must not interrupt gameplay.
test("T18 - Audio works when storage is unavailable",
    function () {

        const storage = {

            getItem() {

                throw new Error("Unavailable");
            },

            setItem() {

                throw new Error("Unavailable");
            }
        };

        const audio = new GameAudio({

            storage
        });

        assert.equal(audio.setVolume(0.5), true);

        assert.equal(
            audio.setSoundEnabled(false),
            true
        );

        assert.equal(audio.volume, 0.5);
    }
);

// T19: Verify background music starts and stops.
test("T19 - Background music starts and stops correctly",
    async function () {

        const { audio, context } =
            await createAudio();

        try {

            audio.setMusicEnabled(true);

            assert.equal(audio.startMusic(), true);

            assert.equal(audio.musicPlaying, true);

            assert.ok(context.oscillators.length > 0);

            const timer = audio.musicTimer;

            // Starting music again must not create another loop.
            audio.startMusic();

            assert.equal(audio.musicTimer, timer);

            audio.setMusicEnabled(false);

            assert.equal(audio.musicPlaying, false);

            assert.equal(audio.musicTimer, null);

            assert.equal(audio.musicVoices.size, 0);

        } finally {

            audio.stopMusic();
        }
    }
);

// T20: Verify sound effects can be disabled.
test("T20 - Disabled sound effects do not play",
    async function () {

        const { audio, context } =
            await createAudio();

        audio.setSoundEnabled(false);

        assert.equal(
            audio.playEffect("move"),
            false
        );

        assert.equal(context.oscillators.length, 0);
    }
);

// T21: Verify the victory melody.
test("T21 - Victory effect schedules the correct notes",
    async function () {

        const { audio, context } =
            await createAudio();

        assert.equal(
            audio.playEffect("victory"),
            true
        );

        assert.equal(context.oscillators.length, 4);

        assert.equal(audio.effectVoices.size, 4);

        audio.setSoundEnabled(false);

        assert.equal(audio.effectVoices.size, 0);
    }
);

// T22: Verify the actual audio gain values.
test("T22 - Volume changes update both audio channels",
    async function () {

        const { audio } = await createAudio();

        audio.setVolume(0.8);

        assert.equal(
            audio.musicGain.gain.value,
            0.8 * 0.25
        );

        assert.equal(
            audio.effectsGain.gain.value,
            0.8 * 0.45
        );

        audio.setVolume(0);

        assert.equal(
            audio.musicGain.gain.value,
            0
        );

        assert.equal(
            audio.effectsGain.gain.value,
            0
        );
    }
);

// T23: Verify tempo changes during gameplay.
test("T23 - Music tempo updates without restarting audio",
    async function () {

        const { audio } = await createAudio();

        try {

            audio.setMusicEnabled(true);

            audio.startMusic();

            const timer = audio.musicTimer;

            assert.equal(
                audio.updateIntensity(120000),
                135
            );

            assert.equal(audio.tempo, 135);

            assert.equal(audio.musicPlaying, true);

            assert.equal(audio.musicTimer, timer);

        } finally {

            audio.stopMusic();
        }
    }
);

// T24: Verify audio cleanup.
test("T24 - Shutdown stops music and sound effects",
    async function () {

        const { audio, context } =
            await createAudio();

        audio.setMusicEnabled(true);

        audio.startMusic();

        audio.playEffect("hint");

        audio.shutdown();

        assert.equal(audio.musicPlaying, false);

        assert.equal(audio.musicTimer, null);

        assert.equal(audio.musicVoices.size, 0);

        assert.equal(audio.effectVoices.size, 0);

        assert.equal(context.state, "suspended");
    }
);

async function runTests() {

    for (const entry of tests) {

        try {

            await entry.callback();

            passed++;

            console.log(`PASS: ${entry.name}`);

        } catch (error) {

            failed++;

            console.error(`FAIL: ${entry.name}`);

            console.error(error.message);
        }
    }

    console.log("\n------------------------------");

    console.log(`Passed: ${passed}`);

    console.log(`Failed: ${failed}`);

    console.log(`Total: ${passed + failed}`);

    console.log("------------------------------");

    if (failed > 0) {

        process.exitCode = 1;
    }
}

runTests();