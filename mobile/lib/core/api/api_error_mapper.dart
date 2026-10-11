import 'package:dio/dio.dart';

import '../../l10n/app_strings.dart';
import '../errors/app_exception.dart';

abstract final class ApiErrorMapper {
  static AppException map(Object error) {
    if (error is AppException) return error;
    if (error is! DioException) {
      return const AppException(
          kind: AppErrorKind.unknown, message: AppStrings.serverError);
    }

    final status = error.response?.statusCode;
    final body = error.response?.data;
    final errorBody = body is Map ? body['error'] : null;
    final meta = body is Map ? body['meta'] : null;
    final message = errorBody is Map && errorBody['message'] is String
        ? errorBody['message'] as String
        : null;
    final code = errorBody is Map ? errorBody['code']?.toString() : null;
    final requestId = meta is Map ? meta['request_id']?.toString() : null;
    final fields = <String, List<String>>{};
    if (errorBody is Map && errorBody['fields'] is Map) {
      for (final entry in (errorBody['fields'] as Map).entries) {
        fields[entry.key.toString()] = (entry.value as List? ?? const [])
            .map((value) => value.toString())
            .toList();
      }
    }

    if (status == 401) {
      return AppException(
        kind: AppErrorKind.authentication,
        message: message ?? AppStrings.sessionExpired,
        code: code,
        requestId: requestId,
      );
    }
    if (status == 409) {
      return AppException(
        kind: AppErrorKind.conflict,
        message: message ?? '状態が更新されています。最新情報を確認してください。',
        code: code,
        requestId: requestId,
      );
    }
    if (status == 422) {
      return AppException(
        kind: AppErrorKind.validation,
        message: message ?? '入力内容を確認してください。',
        code: code,
        requestId: requestId,
        fields: fields,
      );
    }
    if (error.type == DioExceptionType.connectionError ||
        error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.sendTimeout) {
      return AppException(
        kind: AppErrorKind.network,
        message: AppStrings.networkError,
        requestId: requestId,
      );
    }
    return AppException(
      kind: AppErrorKind.server,
      message: message ?? AppStrings.serverError,
      code: code,
      requestId: requestId,
    );
  }
}
