<?php
// ABN88 Party Needs - Client Portal settings. Edit these to match your server.

const DB_HOST = 'localhost';
const DB_NAME = 'abn88_db';       // the same MySQL database used by the admin/staff portal
const DB_USER = 'root';
const DB_PASS = '';

const APP_NAME = 'ABN88 Party Needs';

// Where product / catalog photos live, relative to this folder.
// Example: the admin portal saves 'uploads/products/x.jpg' in the shop root, one folder up.
const SHOP_FILES_URL = '../';

// Reservation rules
const RESERVATION_HOLD_DAYS       = 3;   // items are held until pick-up date + this many days
const RESERVATION_MAX_AHEAD_DAYS  = 30;  // furthest pick-up date a client can choose

// Payment rules
const DOWNPAYMENT_PERCENT = 50;          // "Downpayment" option = this % of the total

// PayMongo (put your TEST secret key here, e.g. sk_test_xxx). Leave empty to use demo mode.
const PAYMONGO_SECRET_KEY = '';
// When no PayMongo key is set, allow a fake "demo payment" button for testing only.
// Set to false before going live.
const ALLOW_DEMO_PAYMENTS = true;

// Design file upload (made-to-order)
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
