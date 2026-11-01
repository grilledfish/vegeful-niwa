import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/market/data/api_market_repository.dart';

void main() {
  test('OpenAPI listing fixture keeps ids and decimals as strings', () {
    final listing = ApiMarketRepository.parseListing({
      'public_id': 'recipe-1',
      'vote_subject_id': '11',
      'title': '試験レシピ',
      'description': '説明',
      'author_name': '作者',
      'recipe_version_id': '4',
      'recipe_type': 'NORMAL',
      'image_url': null,
      'ingredients': [
        {
          'id': '8',
          'name': 'トマト',
          'quantity': '2.000',
          'unit': '個',
        }
      ],
      'published_at': null,
      'has_voted': false,
      'can_vote': true,
      'my_rating': 4,
      'consumption_required': false,
      'rating': {
        'average': '4.30',
        'count': 28,
        'distribution': {'1': 1, '2': 2, '3': 4, '4': 10, '5': 11},
      },
      'status': 'PUBLIC',
    });

    expect(listing.publicId, 'recipe-1');
    expect(listing.imageUrl, isEmpty);
    expect(listing.ingredients.single.quantity, '2.000');
    expect(listing.apiStatus, 'PUBLIC');
    expect(listing.averageRating, '4.30');
    expect(listing.ratingCount, 28);
    expect(listing.myRating, 4);
    expect(listing.consumptionRequired, isFalse);
  });
}
