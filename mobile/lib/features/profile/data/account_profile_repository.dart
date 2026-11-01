import 'package:dio/dio.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_error_mapper.dart';
import '../domain/account_profile.dart';

abstract interface class AccountProfileRepository {
  Future<AccountProfile> fetch();
  Future<AccountProfile> save(AccountProfile profile);
}

class DemoAccountProfileRepository implements AccountProfileRepository {
  AccountProfile _profile = const AccountProfile(
    email: 'demo@vegeful.jp',
    fullName: '丹羽 みどり',
  );

  @override
  Future<AccountProfile> fetch() async => _profile;

  @override
  Future<AccountProfile> save(AccountProfile profile) async {
    if (profile.email.trim().isEmpty || !profile.email.contains('@')) {
      throw const FormatException('正しいメールアドレスを入力してください。');
    }
    if ((profile.fullName ?? '').trim().isEmpty) {
      throw const FormatException('名前を入力してください。');
    }
    _profile = profile;
    return _profile;
  }
}

class ApiAccountProfileRepository implements AccountProfileRepository {
  ApiAccountProfileRepository(this._client);

  final ApiClient _client;

  @override
  Future<AccountProfile> fetch() async {
    try {
      final response =
          await _client.dio.get<Map<String, dynamic>>('/me/account-profile');
      return AccountProfile.fromJson(
          response.data?['data'] as Map<String, dynamic>);
    } on DioException catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<AccountProfile> save(AccountProfile profile) async {
    try {
      final response = await _client.dio.put<Map<String, dynamic>>(
        '/me/account-profile',
        data: {
          'email': profile.email.trim(),
          'full_name': profile.fullName?.trim(),
          'birth_date': _nullable(profile.birthDate),
          'gender': _nullable(profile.gender),
          'postal_code': _nullable(profile.postalCode),
          'prefecture': _nullable(profile.prefecture),
          'city': _nullable(profile.city),
          'address_line': _nullable(profile.addressLine),
        },
      );
      return AccountProfile.fromJson(
          response.data?['data'] as Map<String, dynamic>);
    } on DioException catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  String? _nullable(String? value) {
    final normalized = value?.trim();
    return normalized == null || normalized.isEmpty ? null : normalized;
  }
}
