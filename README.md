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

## FreeRADIUS Configuration

### 1. Install FreeRADIUS

```bash
# Update package lists
apt update

# Install FreeRADIUS and MySQL support
apt install -y freeradius freeradius-mysql freeradius-utils
```

### 2. Create and Configure MySQL User for FreeRADIUS

```bash
# Connect to MySQL as root
mysql -u root -p

# Inside MySQL shell:
CREATE USER 'radius'@'localhost' IDENTIFIED BY 'radpass';
CREATE USER 'radius'@'127.0.0.1' IDENTIFIED BY 'radpass';
GRANT ALL PRIVILEGES ON radius.* TO 'radius'@'localhost';
GRANT ALL PRIVILEGES ON radius.* TO 'radius'@'127.0.0.1';
FLUSH PRIVILEGES;
exit;

# Verify the user can connect
mysql -u radius -p'radpass' -h 127.0.0.1 radius
```

### 3. Configure Database Connection

```bash
# Create symbolic link to enable SQL module
cd /etc/freeradius/3.0/mods-enabled/
ln -sf ../mods-available/sql sql

# Back up the original configuration
cp /etc/freeradius/3.0/mods-available/sql /etc/freeradius/3.0/mods-available/sql.bak

# Edit SQL configuration
nano /etc/freeradius/3.0/mods-available/sql
```

Update the configuration with your database details:

```
sql {
    driver = "rlm_sql_mysql"
    dialect = "mysql"
    
    # Connection info
    server = "127.0.0.1"
    port = 3306
    login = "radius"
    password = "radpass"
    
    # Database name
    radius_db = "radius"
    
    # Connection pooling
    min_connections = 5
    max_connections = 25
    
    # Authentication pool
    authentication_pool = yes
    
    # Table configuration
    acct_table1 = "radacct"
    acct_table2 = "radacct"
    postauth_table = "radpostauth"
    authcheck_table = "radcheck"
    authreply_table = "radreply"
    groupcheck_table = "radgroupcheck"
    groupreply_table = "radgroupreply"
    usergroup_table = "radusergroup"
    
    # Remove stale sessions
    delete_stale_sessions = yes
}
```

**Important:** If you encounter SSL/TLS errors, comment out or fix the TLS section in the SQL configuration:

```bash
# Edit SQL configuration file
nano /etc/freeradius/3.0/mods-available/sql
```

Find the TLS section and comment it out if not using SSL for database connection:

```
# tls {
#    ca_file = "/etc/ssl/certs/my_ca.crt"
#    # Other TLS settings...
# }
```

### 4. Enable SQL Authentication

```bash
# Edit the default site configuration
nano /etc/freeradius/3.0/sites-enabled/default
```

In the `authorize`, `accounting`, `session`, and `post-auth` sections, make sure `sql` is uncommented.

### 5. Configure NAS Clients

```bash
# Edit clients configuration
nano /etc/freeradius/3.0/clients.conf
```

Add your NAS clients (routers/access points):

```
client router_name {
    ipaddr = 192.168.1.1  # Your router IP
    secret = your_shared_secret
    shortname = router1
    nas_type = other
}
```

### 6. Create Required Tables

```bash
# Import the schema
yes | mysql -u radius -p'radpass' radius < /etc/freeradius/3.0/mods-config/sql/main/mysql/schema.sql
```

### 7. Set Proper Permissions

```bash
# Set correct ownership
chown -R freerad:freerad /etc/freeradius/3.0/
chown -R freerad:freerad /var/log/freeradius/
```

### 8. Test Configuration and Start Service

```bash
# Check configuration syntax
freeradius -XC

# If everything looks good, start and enable FreeRADIUS
systemctl restart freeradius
systemctl enable freeradius
systemctl status freeradius
```

### 9. Test Authentication

```bash
# Replace USERNAME with an actual username from your database
radtest USERNAME PASSWORD localhost 0 testing123
```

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
