import type { CapacitorConfig } from '@capacitor/cli';

/**
 * Native project configuration.
 *
 * The API host is deliberately NOT configured here: Capacitor serves the
 * bundled application locally. The PHP API endpoint is configured centrally
 * in src/config/api.js and can be changed without touching individual screens.
 *
 * Keep "server.url" unset in committed/release configuration. It is intended
 * for temporary live-reload only and would make the installed app depend on a
 * remote web page instead of its bundled assets.
 */
const config: CapacitorConfig = {
  appId: 'de.tomgermany.planung',
  appName: 'Dienstplanung',
  webDir: 'dist',
  android: {
    allowMixedContent: false,
  },
};

export default config;
