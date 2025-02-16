# ISP Billing System

A comprehensive billing system for Internet Service Providers, built with Laravel 11.31. The system integrates with M-Pesa for payments, Africa's Talking for SMS notifications, and FreeRADIUS for network access control.

## Features

- 🏢 **Customer Management**
  - Customer profiles
  - Subscription tracking
  - Usage monitoring

- 💰 **Payment Integration**
  - M-Pesa integration
  - Real-time payment processing
  - Payment history tracking

- 📱 **SMS Notifications**
  - Payment confirmations
  - Service activation notices
  - Usage alerts

- 🌐 **Network Integration**
  - FreeRADIUS integration
  - Bandwidth management
  - PPPoE support

- 📊 **Reporting**
  - Revenue reports
  - Usage statistics
  - Customer analytics

## Prerequisites

- PHP 8.2 or higher
- Laravel 11.31
- MySQL 8.0 or higher
- Composer
- FreeRADIUS server
- M-Pesa Daraja API credentials
- Africa's Talking API credentials

## Installation

### Database Setup

1. Create the main application database:
   ```sql
   CREATE DATABASE IF NOT EXISTS isp_billing;
   ```

2. Create the RADIUS database:
   ```sql
   CREATE DATABASE IF NOT EXISTS radius;
   ```

### Application Setup

1. Clone the repository:
   ```bash
   git clone https://github.com/yourusername/isp-billing.git
   cd isp-billing
   ```

2. Install dependencies:
   ```bash
   # If running as root
   COMPOSER_ALLOW_SUPERUSER=1 composer install
   # If running as regular user
   composer install
   ```

3. Copy environment file:
   ```bash
   cp .env.example .env
   ```

4. Generate application key:
   ```bash
   php artisan key:generate
   ```

5. Configure your database in `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=isp_billing
   DB_USERNAME=your_username
   DB_PASSWORD=your_password
   ```

6. Configure FreeRADIUS database:
   ```env
   RADIUS_CONNECTION=mysql
   RADIUS_HOST=127.0.0.1
   RADIUS_PORT=3306
   RADIUS_DATABASE=radius
   RADIUS_USERNAME=radius
   RADIUS_PASSWORD=radpass
   ```

7. Configure M-Pesa credentials:
   ```env
   MPESA_CONSUMER_KEY=your_consumer_key
   MPESA_CONSUMER_SECRET=your_consumer_secret
   MPESA_PASSKEY=your_passkey
   MPESA_SHORTCODE=your_shortcode
   MPESA_CALLBACK_URL=https://your-domain.com/api/mpesa/callback
   ```

8. Configure Africa's Talking credentials:
   ```env
   AT_USERNAME=your_username
   AT_API_KEY=your_api_key
   AT_SENDER_ID=your_sender_id
   ```

9. Run database migrations and seeders:
   ```bash
   # Run migrations
   yes | php artisan migrate

   # Run database seeders
   php artisan db:seed
   ```

   This will:
   - Create all necessary database tables
   - Create default roles (super-admin, admin, staff, customer)
   - Set up permissions for all entities
   - Create default users with the following credentials:
     
     **Admin User:**
     - Email: admin@example.com
     - Password: password
     
     **Test Customer:**
     - Email: customer@example.com
     - Password: password
     - RADIUS Username: testcustomer
     - RADIUS Password: testpass123

## Testing

1. Test M-Pesa integration:
   ```bash
   php artisan mpesa:test-payment 254722000000
   ```

2. Test SMS functionality:
   ```bash
   php artisan sms:test 254722000000
   ```

## Production Deployment

1. Update environment variables for production
2. Configure secure HTTPS
3. Set up proper M-Pesa callback URL
4. Switch Africa's Talking to production mode
5. Configure proper FreeRADIUS settings

## Security

- Keep your API credentials secure
- Use HTTPS in production
- Regularly update dependencies
- Monitor system logs
- Back up your database regularly

## Contributing

1. Fork the repository
2. Create your feature branch
3. Commit your changes
4. Push to the branch
5. Create a new Pull Request

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.
