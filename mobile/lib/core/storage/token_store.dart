import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../auth/auth_tokens.dart';

abstract interface class TokenStore {
  Future<AuthTokens?> read();
  Future<void> write(AuthTokens tokens);
  Future<void> clear();
}

class SecureTokenStore implements TokenStore {
  SecureTokenStore([FlutterSecureStorage? storage])
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
            );

  static const _accessKey = 'auth.access_token';
  static const _expiresAtKey = 'auth.expires_at';
  final FlutterSecureStorage _storage;

  @override
  Future<AuthTokens?> read() async {
    final values = await Future.wait([
      _storage.read(key: _accessKey),
      _storage.read(key: _expiresAtKey),
    ]);
    if (values[0] == null || values[1] == null) return null;
    final expiresAt = DateTime.tryParse(values[1]!);
    if (expiresAt == null) return null;
    final tokens = AuthTokens(accessToken: values[0]!, expiresAt: expiresAt);
    if (tokens.isExpired) {
      await clear();
      return null;
    }
    return tokens;
  }

  @override
  Future<void> write(AuthTokens tokens) async {
    await _storage.write(key: _accessKey, value: tokens.accessToken);
    await _storage.write(
      key: _expiresAtKey,
      value: tokens.expiresAt.toUtc().toIso8601String(),
    );
  }

  @override
  Future<void> clear() => _storage.deleteAll();
}
