import 'dart:io';

import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';

import '../storage/token_store.dart';
import 'api_config.dart';

class ApiClient {
  ApiClient({required TokenStore tokenStore, Dio? dio})
      : _tokenStore = tokenStore,
        dio = dio ??
            Dio(
              BaseOptions(
                baseUrl: ApiConfig.baseUrl,
                connectTimeout: const Duration(seconds: 15),
                receiveTimeout: const Duration(seconds: 30),
                sendTimeout: const Duration(seconds: 30),
                responseType: ResponseType.json,
                headers: const {
                  'Accept': 'application/json',
                  'Accept-Language': 'ja'
                },
              ),
            ) {
    this.dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          options.headers['X-Request-ID'] = const Uuid().v4();
          options.headers['X-App-Version'] = '0.1.0';
          options.headers['X-Device-Type'] = Platform.isIOS ? 'ios' : 'android';
          final tokens = await _tokenStore.read();
          if (tokens != null) {
            options.headers['Authorization'] = 'Bearer ${tokens.accessToken}';
          }
          handler.next(options);
        },
      ),
    );
  }

  final TokenStore _tokenStore;
  final Dio dio;

  Options writeOptions(String idempotencyKey) => Options(
        headers: {'Idempotency-Key': idempotencyKey},
      );
}
