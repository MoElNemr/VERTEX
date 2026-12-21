import { onUnmounted, ref } from 'vue';
import { showToast } from '@/services/notifications';

export function useAudioPlayer() {
  const currentPlayingAudioId = ref(null);
  const audioProgress = ref(0);
  const currentAudioTime = ref('0:00');
  let activeAudioElement = null;

  function stopAudio() {
    if (activeAudioElement) {
      activeAudioElement.pause();
      activeAudioElement = null;
    }
    currentPlayingAudioId.value = null;
    audioProgress.value = 0;
    currentAudioTime.value = '0:00';
  }

  function togglePlayAudio(msgId, audioUrl) {
    if (!audioUrl) {
      return;
    }

    if (currentPlayingAudioId.value === msgId && activeAudioElement && !activeAudioElement.paused) {
      activeAudioElement.pause();
      currentPlayingAudioId.value = null;
      return;
    }

    stopAudio();
    currentPlayingAudioId.value = msgId;
    activeAudioElement = new Audio(audioUrl);
    activeAudioElement.play().catch(() => {
      showToast('تعذر تشغيل المقطع الصوتي.', 'warning');
      stopAudio();
    });

    activeAudioElement.ontimeupdate = () => {
      if (activeAudioElement && activeAudioElement.duration) {
        const current = activeAudioElement.currentTime;
        const duration = activeAudioElement.duration;
        audioProgress.value = (current / duration) * 100;
        const mins = Math.floor(current / 60);
        const secs = Math.floor(current % 60);
        currentAudioTime.value = `${mins}:${secs < 10 ? '0' : ''}${secs}`;
      }
    };

    activeAudioElement.onended = () => {
      stopAudio();
    };
  }

  onUnmounted(() => {
    stopAudio();
  });

  return {
    currentPlayingAudioId,
    audioProgress,
    currentAudioTime,
    togglePlayAudio,
    stopAudio,
  };
}
