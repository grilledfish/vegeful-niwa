class MarketProfile {
  const MarketProfile({
    required this.displayName,
    required this.status,
    this.bio,
    this.iconIdentifier,
    this.iconUrl,
    this.updatedAt,
  });

  final String displayName;
  final String? bio;
  final String? iconIdentifier;
  final String? iconUrl;
  final String status;
  final DateTime? updatedAt;

  factory MarketProfile.fromJson(Map<String, dynamic> json) => MarketProfile(
        displayName: json['display_name']?.toString() ?? '',
        bio: json['bio']?.toString(),
        iconIdentifier: json['icon_identifier']?.toString(),
        iconUrl: json['icon_url']?.toString(),
        status: json['status']?.toString() ?? 'ACTIVE',
        updatedAt: DateTime.tryParse(json['updated_at']?.toString() ?? ''),
      );
}
