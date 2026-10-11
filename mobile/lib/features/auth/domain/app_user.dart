class AppUser {
  const AppUser({required this.id, required this.name, required this.email});

  final String id;
  final String name;
  final String email;

  factory AppUser.fromJson(Map<String, dynamic> json) => AppUser(
        id: json['id'].toString(),
        name:
            json['name']?.toString() ?? json['display_name']?.toString() ?? '',
        email: json['email']?.toString() ?? '',
      );
}
