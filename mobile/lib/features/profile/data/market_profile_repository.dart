import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_error_mapper.dart';
import '../domain/market_profile.dart';

abstract interface class MarketProfileRepository {
  Future<MarketProfile?> fetch();
  Future<MarketProfile> save({required String displayName, String? bio});
}

class DemoMarketProfileRepository implements MarketProfileRepository {
  MarketProfile? _profile;

  @override
  Future<MarketProfile?> fetch() async => _profile;

  @override
  Future<MarketProfile> save({required String displayName, String? bio}) async {
    final name = displayName.trim();
    if (name.isEmpty || name.length > 100) {
      throw const FormatException('表示名は1〜100文字で入力してください。');
    }
    final normalizedBio = bio?.trim();
    if ((normalizedBio?.length ?? 0) > 2000) {
      throw const FormatException('紹介文は2000文字以内で入力してください。');
    }
    _profile = MarketProfile(
      displayName: name,
      bio: normalizedBio?.isEmpty == true ? null : normalizedBio,
      status: 'ACTIVE',
      updatedAt: DateTime.now(),
    );
    return _profile!;
  }
}

class ApiMarketProfileRepository implements MarketProfileRepository {
  ApiMarketProfileRepository(this._client);

  final ApiClient _client;

  @override
  Future<MarketProfile?> fetch() async {
    try {
      final response =
          await _client.dio.get<Map<String, dynamic>>('/me/market-profile');
      final data = response.data?['data'];
      return data is Map<String, dynamic> ? MarketProfile.fromJson(data) : null;
    } on DioException catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<MarketProfile> save({required String displayName, String? bio}) async {
    try {
      final response = await _client.dio.put<Map<String, dynamic>>(
        '/me/market-profile',
        data: {'display_name': displayName.trim(), 'bio': bio?.trim()},
        options: _client.writeOptions(const Uuid().v4()),
      );
      return MarketProfile.fromJson(
        response.data?['data'] as Map<String, dynamic>,
      );
    } on DioException catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }
}
