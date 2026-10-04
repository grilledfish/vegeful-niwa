import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/core/api/api_error_mapper.dart';
import 'package:vegeful_recipe_market/core/errors/app_exception.dart';

void main() {
  test('maps validation response including fields and request id', () {
    final response = Response<dynamic>(
      requestOptions: RequestOptions(path: '/test'),
      statusCode: 422,
      data: {
        'error': {
          'code': 'VALIDATION_FAILED',
          'message': '入力内容を確認してください。',
          'fields': {
            'title': ['必須です。']
          },
        },
        'meta': {'request_id': 'request-1'},
      },
    );
    final mapped = ApiErrorMapper.map(
      DioException(requestOptions: response.requestOptions, response: response),
    );

    expect(mapped.kind, AppErrorKind.validation);
    expect(mapped.code, 'VALIDATION_FAILED');
    expect(mapped.fields['title'], ['必須です。']);
    expect(mapped.requestId, 'request-1');
  });

  test('maps connection failure without leaking request details', () {
    final mapped = ApiErrorMapper.map(
      DioException(
        requestOptions: RequestOptions(path: '/secret'),
        type: DioExceptionType.connectionError,
      ),
    );

    expect(mapped.kind, AppErrorKind.network);
    expect(mapped.toString(), isNot(contains('/secret')));
  });
}
