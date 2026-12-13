import test from 'node:test';
import assert from 'node:assert/strict';
import {
  clearRefreshToken,
  getInstallationId,
  isNativeApp,
  readRefreshToken,
  storeRefreshToken,
} from './native-secure-storage.js';

test('Web/PWA never accesses the native secure-storage plugin', async () => {
  assert.equal(isNativeApp(), false);
  await assert.rejects(getInstallationId(), { message: 'NATIVE_STORAGE_NOT_AVAILABLE' });
  await assert.rejects(readRefreshToken(), { message: 'NATIVE_STORAGE_NOT_AVAILABLE' });
  await assert.rejects(clearRefreshToken(), { message: 'NATIVE_STORAGE_NOT_AVAILABLE' });
  await assert.rejects(
    storeRefreshToken('r'.repeat(43)),
    { message: 'NATIVE_STORAGE_NOT_AVAILABLE' },
  );
});
