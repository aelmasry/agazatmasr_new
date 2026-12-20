-- CityTours schema AFTER P0-11 (DB version 1.2) -- generated 2026-10-23 02:19:16

CREATE TABLE "wp_airports" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "airport" varchar(255) DEFAULT NULL,
  "city" varchar(255) DEFAULT NULL,
  "country" varchar(255) DEFAULT NULL,
  "code" varchar(20) DEFAULT NULL,
  "normalise" varchar(255) DEFAULT NULL,
  PRIMARY KEY ("id"),
  KEY "city" ("city"),
  KEY "code" ("code")
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_add_service_bookings" (
  "id" bigint NOT NULL AUTO_INCREMENT,
  "order_id" bigint DEFAULT NULL,
  "add_service_id" bigint DEFAULT NULL,
  "qty" bigint DEFAULT '0',
  "total_price" decimal(16,2) DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_add_services" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "title" varchar(255) DEFAULT NULL,
  "price" bigint DEFAULT NULL,
  "per_person" tinyint(1) DEFAULT '0',
  "inc_child" tinyint(1) DEFAULT '0',
  "icon_class" varchar(255) DEFAULT NULL,
  "post_id" bigint DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_currencies" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "currency_code" varchar(10) NOT NULL,
  "currency_label" varchar(255) NOT NULL,
  "currency_symbol" varchar(10) DEFAULT NULL,
  "exchange_rate" decimal(16,8) DEFAULT '1.00000000',
  "other" text,
  PRIMARY KEY ("id")
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_hotel_bookings" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "hotel_id" bigint unsigned DEFAULT NULL,
  "room_type_id" bigint unsigned DEFAULT NULL,
  "rooms" tinyint unsigned DEFAULT '0',
  "adults" tinyint unsigned DEFAULT '0',
  "kids" tinyint unsigned DEFAULT '0',
  "room_price" decimal(16,2) DEFAULT '0.00',
  "tax" decimal(16,2) DEFAULT '0.00',
  "total_price" decimal(16,2) DEFAULT '0.00',
  "order_id" bigint DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_hotel_vacancies" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "date_from" date DEFAULT '0000-00-00',
  "date_to" date DEFAULT '9999-12-31',
  "hotel_id" bigint unsigned DEFAULT NULL,
  "room_type_id" bigint unsigned DEFAULT NULL,
  "rooms" tinyint unsigned DEFAULT NULL,
  "price_per_room" decimal(16,2) DEFAULT '0.00',
  "price_per_person" decimal(16,2) DEFAULT '0.00',
  "price_per_child" text,
  "other" text,
  "price_per_child2" text,
  "active" tinyint(1) NOT NULL DEFAULT '1',
  "promotion" tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY ("id")
) ENGINE=MyISAM AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_order" (
  "id" bigint NOT NULL AUTO_INCREMENT,
  "first_name" varchar(255) DEFAULT NULL,
  "last_name" varchar(255) DEFAULT NULL,
  "email" varchar(255) DEFAULT NULL,
  "phone" varchar(255) DEFAULT NULL,
  "country" varchar(255) DEFAULT NULL,
  "address1" varchar(255) DEFAULT NULL,
  "address2" varchar(255) DEFAULT NULL,
  "city" varchar(255) DEFAULT NULL,
  "state" varchar(255) DEFAULT NULL,
  "zip" varchar(255) DEFAULT NULL,
  "special_requirements" text CHARACTER SET latin1 COLLATE latin1_swedish_ci,
  "total_price" decimal(16,2) DEFAULT '0.00',
  "total_adults" int DEFAULT '0',
  "total_kids" int DEFAULT '0',
  "date_from" date DEFAULT NULL,
  "date_to" date DEFAULT NULL,
  "post_id" bigint DEFAULT NULL,
  "booking_no" bigint DEFAULT NULL,
  "pin_code" int DEFAULT NULL,
  "status" varchar(20) DEFAULT 'new',
  "deposit_paid" tinyint(1) DEFAULT '0',
  "deposit_price" decimal(16,2) DEFAULT '0.00',
  "currency_code" varchar(8) DEFAULT NULL,
  "exchange_rate" decimal(16,8) DEFAULT NULL,
  "other" text CHARACTER SET latin1 COLLATE latin1_swedish_ci,
  "created" datetime DEFAULT NULL,
  "mail_sent" tinyint(1) DEFAULT '0',
  "updated" datetime DEFAULT NULL,
  "post_type" varchar(20) DEFAULT NULL,
  "payment_method" varchar(50) DEFAULT NULL,
  "location" varchar(255) DEFAULT NULL,
  "location_desc" text,
  "paid" tinyint(1) NOT NULL DEFAULT '0',
  "operator_id" bigint unsigned DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_reviews" (
  "id" int NOT NULL AUTO_INCREMENT,
  "date" datetime NOT NULL,
  "reviewer_name" varchar(150) DEFAULT NULL,
  "reviewer_email" varchar(150) DEFAULT NULL,
  "reviewer_ip" varchar(15) DEFAULT NULL,
  "review_text" text,
  "review_rating" decimal(2,1) DEFAULT '0.0',
  "review_rating_detail" varchar(150) DEFAULT '0',
  "post_id" int NOT NULL DEFAULT '0',
  "status" varchar(20) DEFAULT '0',
  "other" text,
  "booking_no" int DEFAULT NULL,
  "pin_code" int DEFAULT NULL,
  "user_id" bigint unsigned DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_tour_bookings" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "tour_id" bigint unsigned DEFAULT NULL,
  "st_id" tinyint(1) DEFAULT '0',
  "tour_date" date DEFAULT '0000-00-00',
  "adults" tinyint unsigned DEFAULT '0',
  "kids" tinyint unsigned DEFAULT '0',
  "total_price" decimal(16,2) DEFAULT '0.00',
  "order_id" bigint unsigned DEFAULT NULL,
  "details" text,
  PRIMARY KEY ("id")
) ENGINE=MyISAM AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_tour_schedule_meta" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "schedule_id" bigint DEFAULT NULL,
  "day" tinyint(1) DEFAULT NULL,
  "is_closed" tinyint(1) DEFAULT NULL,
  "open_time" varchar(255) DEFAULT NULL,
  "close_time" varchar(255) DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb3;

CREATE TABLE "wp_ct_tour_schedules" (
  "id" bigint unsigned NOT NULL AUTO_INCREMENT,
  "tour_id" bigint NOT NULL,
  "ts_id" bigint DEFAULT NULL,
  "from" date DEFAULT NULL,
  "to" date DEFAULT NULL,
  PRIMARY KEY ("id")
) ENGINE=MyISAM AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb3;

