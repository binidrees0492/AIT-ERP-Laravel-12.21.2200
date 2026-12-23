import { ref, computed, onUnmounted } from 'vue';

export function useVoiceRecorder() {
    const MAX_RECORDING_SECONDS = 60;
    const isSupported = typeof window !== 'undefined' && Boolean(navigator?.mediaDevices?.getUserMedia && window?.MediaRecorder);
    const SpeechRecognitionClass = typeof window !== 'undefined' ? (window.SpeechRecognition || window.webkitSpeechRecognition || null) : null;
    const isSpeechSupported = Boolean(SpeechRecognitionClass);

    const isRecording = ref(false);
    const isPaused = ref(false);
    const recordingTime = ref(0);
    const limitReached = ref(false);
    const liveTranscript = ref('');
    const interimTranscript = ref('');
    const audioBlob = ref(null);
    const audioUrl = ref(null);
    const audioFile = ref(null);
    const selectedLang = ref('en-PK');
    const recordingError = ref(null);

    let mediaRecorder = null;
    let audioStream = null;
    let audioChunks = [];
    let timerInterval = null;
    let recognitionInstance = null;

    const formattedTime = computed(() => {
        const mins = Math.floor(recordingTime.value / 60);
        const secs = recordingTime.value % 60;
        return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
    });

    const fullTranscript = computed(() => {
        const finalPart = liveTranscript.value.trim();
        const interimPart = interimTranscript.value.trim();
        if (finalPart && interimPart) return `${finalPart} ${interimPart}`;
        return finalPart || interimPart || '';
    });

    const startRecording = async (options = {}) => {
        recordingError.value = null;
        if (!isSupported) {
            recordingError.value = 'Audio recording is not supported in this browser.';
            return false;
        }

        try {
            audioChunks = [];
            audioBlob.value = null;
            if (audioUrl.value) {
                URL.revokeObjectURL(audioUrl.value);
                audioUrl.value = null;
            }
            audioFile.value = null;
            liveTranscript.value = '';
            interimTranscript.value = '';
            recordingTime.value = 0;
            limitReached.value = false;

            audioStream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                },
            });

            // Initialize MediaRecorder
            const mimeType = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
                ? 'audio/webm;codecs=opus'
                : (MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : 'audio/ogg');

            mediaRecorder = new MediaRecorder(audioStream, { mimeType });

            mediaRecorder.ondataavailable = (e) => {
                if (e.data && e.data.size > 0) {
                    audioChunks.push(e.data);
                }
            };

            mediaRecorder.onstop = () => {
                if (audioChunks.length > 0) {
                    const blob = new Blob(audioChunks, { type: mimeType });
                    audioBlob.value = blob;
                    audioUrl.value = URL.createObjectURL(blob);
                    
                    const ext = mimeType.includes('webm') ? 'webm' : (mimeType.includes('ogg') ? 'ogg' : 'wav');
                    const fileName = `voice_note_${Date.now()}.${ext}`;
                    audioFile.value = new File([blob], fileName, { type: mimeType });
                }
            };

            mediaRecorder.start(250); // collect 250ms chunks
            isRecording.value = true;
            isPaused.value = false;

            // Timer (auto-stop at 1 minute / 60s)
            timerInterval = setInterval(() => {
                recordingTime.value++;
                if (recordingTime.value >= MAX_RECORDING_SECONDS) {
                    limitReached.value = true;
                    stopRecording();
                }
            }, 1000);

            // Speech-to-Text Recognition for Real-time Transcription
            if (isSpeechSupported) {
                try {
                    recognitionInstance = new SpeechRecognitionClass();
                    recognitionInstance.continuous = true;
                    recognitionInstance.interimResults = true;
                    recognitionInstance.maxAlternatives = 3;
                    recognitionInstance.lang = options.lang || selectedLang.value || 'en-PK';

                    recognitionInstance.onresult = (event) => {
                        let finalStr = '';
                        let interimStr = '';
                        for (let i = 0; i < event.results.length; ++i) {
                            const res = event.results[i];
                            // Pick the highest-confidence alternative when available
                            let best = res[0];
                            for (let j = 1; j < res.length; ++j) {
                                if ((res[j]?.confidence || 0) > (best?.confidence || 0)) {
                                    best = res[j];
                                }
                            }
                            const text = (best?.transcript || '').trim();
                            if (!text) continue;
                            if (res.isFinal) {
                                finalStr += text + ' ';
                            } else {
                                interimStr += text + ' ';
                            }
                        }
                        // Replace instead of appending to prevent duplicate sentences
                        liveTranscript.value = finalStr.replace(/\s+/g, ' ').trim();
                        interimTranscript.value = interimStr.replace(/\s+/g, ' ').trim();
                    };

                    recognitionInstance.onerror = (err) => {
                        console.warn('SpeechRecognition warning:', err);
                    };

                    recognitionInstance.start();
                } catch (e) {
                    console.warn('Could not start speech recognition:', e);
                }
            }

            return true;
        } catch (err) {
            console.error('Failed to start recording:', err);
            recordingError.value = err.message || 'Microphone access denied or unavailable.';
            stopRecording();
            return false;
        }
    };

    const stopRecording = () => {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }

        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            try {
                mediaRecorder.stop();
            } catch (e) {}
        }

        if (recognitionInstance) {
            try {
                recognitionInstance.stop();
            } catch (e) {}
            recognitionInstance = null;
        }

        if (audioStream) {
            audioStream.getTracks().forEach((t) => t.stop());
            audioStream = null;
        }

        isRecording.value = false;
        isPaused.value = false;
        interimTranscript.value = '';
    };

    const cancelRecording = () => {
        stopRecording();
        audioChunks = [];
        audioBlob.value = null;
        if (audioUrl.value) {
            URL.revokeObjectURL(audioUrl.value);
            audioUrl.value = null;
        }
        audioFile.value = null;
        liveTranscript.value = '';
        interimTranscript.value = '';
        recordingTime.value = 0;
    };

    const resetAudio = () => {
        cancelRecording();
    };

    onUnmounted(() => {
        stopRecording();
        if (audioUrl.value) {
            URL.revokeObjectURL(audioUrl.value);
        }
    });

    return {
        isSupported,
        isSpeechSupported,
        isRecording,
        isPaused,
        recordingTime,
        maxDuration: MAX_RECORDING_SECONDS,
        limitReached,
        formattedTime,
        liveTranscript,
        interimTranscript,
        fullTranscript,
        audioBlob,
        audioUrl,
        audioFile,
        selectedLang,
        recordingError,
        startRecording,
        stopRecording,
        cancelRecording,
        resetAudio,
    };
}
