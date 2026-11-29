import type { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: 'com.vertex.app',
  appName: 'VERTEX',
  webDir: 'dist',
  server: {
    androidScheme: 'https',
  },
};

export default config;
