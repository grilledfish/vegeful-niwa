import 'package:dio/dio.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_error_mapper.dart';
import '../../../core/auth/auth_tokens.dart';
import '../../../core/storage/token_store.dart';
import '../domain/app_user.dart';

abstract interface class AuthRepository {
  Future<AppUser?> restore();
  Future<AppUser> login({required String email, required String password});
  Future<void> logout();
}

class DemoAuthRepository implements AuthRepository {
  bool _signedIn = false;

  @override
  Future<AppUser?> restore() async => _signedIn
      ? const AppUser(
          id: 'demo-user',
          name: 'にわ みどり',
          email: 'demo@vegeful.jp',
        )
      : null;

  @override
  Future<AppUser> login(
      {required String email, required String password}) async {
    await Future<void>.delayed(const Duration(milliseconds: 500));
    if (!email.contains('@') || password.length < 8) {
      throw const FormatException('メールアドレスまたはパスワードを確認してください。');
    }
    _signedIn = true;
    return AppUser(id: 'demo-user', name: 'にわ みどり', email: email.trim());
  }

  @override
  Future<void> logout() async => _signedIn = false;
}

class ApiAuthRepository implements AuthRepository {
  ApiAuthRepository({required ApiClient client, required TokenStore tokenStore})
      : _client = client,
        _tokenStore = tokenStore;

  final ApiClient _client;
  final TokenStore _tokenStore;

  @override
  Future<AppUser?> restore() async {
    if (await _tokenStore.read() == null) return null;
    try {
      final response = await _client.dio.get<Map<String, dynamic>>('/auth/me');
      return AppUser.fromJson(_data(response.data));
    } on DioException catch (error) {
      if (error.response?.statusCode == 401) await _tokenStore.clear();
      rethrow;
    }
  }

  @override
  Future<AppUser> login(
      {required String email, required String password}) async {
    try {
      final response = await _client.dio.post<Map<String, dynamic>>(
        '/auth/login',
        data: {'email': email, 'password': password},
      );
      final data = _data(response.data);
      final tokenData = data['tokens'] is Map<String, dynamic>
          ? data['tokens'] as Map<String, dynamic>
          : data;
      await _tokenStore.write(
        AuthTokens(
          accessToken: tokenData['access_token'].toString(),
          refreshToken: tokenData['refresh_token'].toString(),
        ),
      );
      final user = data['user'];
      return AppUser.fromJson(user is Map<String, dynamic> ? user : data);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<void> logout() async {
    try {
      await _client.dio.post<void>('/auth/logout');
    } catch (_) {
      // Server-side logout is best effort; local secrets must always be removed.
    } finally {
      await _tokenStore.clear();
    }
  }

  Map<String, dynamic> _data(Map<String, dynamic>? body) {
    final data = body?['data'];
    return data is Map<String, dynamic> ? data : body ?? <String, dynamic>{};
  }
}
