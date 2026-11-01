class AccountProfile {
  const AccountProfile({
    required this.email,
    this.fullName,
    this.birthDate,
    this.age,
    this.gender,
    this.postalCode,
    this.prefecture,
    this.city,
    this.addressLine,
  });

  final String email;
  final String? fullName;
  final String? birthDate;
  final int? age;
  final String? gender;
  final String? postalCode;
  final String? prefecture;
  final String? city;
  final String? addressLine;

  factory AccountProfile.fromJson(Map<String, dynamic> json) => AccountProfile(
        email: json['email']?.toString() ?? '',
        fullName: json['full_name']?.toString(),
        birthDate: json['birth_date']?.toString(),
        age: json['age'] is int ? json['age'] as int : null,
        gender: json['gender']?.toString(),
        postalCode: json['postal_code']?.toString(),
        prefecture: json['prefecture']?.toString(),
        city: json['city']?.toString(),
        addressLine: json['address_line']?.toString(),
      );
}
