enum AppErrorKind {
  authentication,
  validation,
  conflict,
  network,
  server,
  unknown
}

class AppException implements Exception {
  const AppException({
    required this.kind,
    required this.message,
    this.code,
    this.requestId,
    this.fields = const {},
  });

  final AppErrorKind kind;
  final String message;
  final String? code;
  final String? requestId;
  final Map<String, List<String>> fields;

  @override
  String toString() => 'AppException($kind, $code, requestId: $requestId)';
}
