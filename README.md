# Freento MCP for Magento 2 — User Guide

Connect your Magento 2 store to AI assistants like Claude and ChatGPT using the Model Context Protocol (MCP).

## Table of Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
  - [Claude Code](#claude-code)
  - [Claude Desktop](#claude-desktop)
  - [ChatGPT](#chatgpt)
- [Available Tools](#available-tools)
- [Usage Examples](#usage-examples)
- [Filtering & Operators](#filtering--operators)
- [Aggregation & Analytics](#aggregation--analytics)
- [Troubleshooting](#troubleshooting)
- [Security](#security)

## Overview

Freento MCP is a Magento 2 extension that implements the [Model Context Protocol](https://modelcontextprotocol.io/) — an open standard for connecting AI assistants to external data sources. With this extension, you can:

- Query orders, products, customers, and inventory using natural language
- Generate sales reports and analytics on the fly
- Monitor system health (PHP, MySQL, cache, search engine versions)
- Audit admin users and security settings

The module gives AI assistants **read-only** access. To let them create and update store data, add [Freento MCP Write](https://github.com/Freento/Magento-2-MCP-write) — see [Write Tools](#write-tools-mcp-write-add-on).

**How it works:**

```
┌─────────────────┐         ┌─────────────────┐         ┌─────────────────┐
│  AI Assistant   │  HTTP   │  Freento MCP    │         │   Magento 2 /   │
│  (Claude/GPT)   │ ◄─────► │  Server         │ ◄─────► │Server Resources │
└─────────────────┘ JSON-RPC└─────────────────┘         └─────────────────┘
```

The MCP server acts as a secure bridge between AI assistants and your Magento installation, providing access to various store resources including the database, configuration, and other Magento subsystems.

## Requirements

- Magento 2.4.x (Open Source or Commerce)
- PHP 8.1 or higher
- An MCP-compatible AI client (Claude Code, Claude Desktop, or ChatGPT with MCP plugin)

## Installation

### Via Composer (Recommended)

```bash
composer require freento/module-mcp
php bin/magento module:enable Freento_Base Freento_Mcp
php bin/magento setup:upgrade
php bin/magento cache:flush
```

### Manual Installation

1. Download the module and extract to `app/code/Freento/Mcp/`
2. Download [Freento Base](https://github.com/Freento/base) (`freento/base`, required dependency) and extract to `app/code/Freento/Base/`
3. Enable the modules:

```bash
php bin/magento module:enable Freento_Base Freento_Mcp
php bin/magento setup:upgrade
php bin/magento cache:flush
```

### Verify Installation

```bash
php bin/magento module:status Freento_Mcp
```

Expected output: `Module is enabled`

## Configuration

### Step 1: Create ACL Role

1. In Magento Admin, go to **Freento > Freento MCP > ACL Rules**
2. Click **Add New Role**
3. Enter a name (e.g., "AI Assistant")
4. Choose the **Access Type**:
   - **All Tools** — the role can use every tool
   - **Specified** — check the tools the role can use in **Allowed Tools** (grouped by module)
5. **Save** the role

### Step 2: Create OAuth Client

1. Go to **Freento > Freento MCP > AI MCP Clients**
2. Click **Add New Client**
3. Enter a name (e.g., "Claude Code")
4. Select the ACL Role created in Step 1
5. **Save** the client
6. Copy the **Client ID** and **Client Secret**

### Step 3: Generate Access Token or OTP

For clients configured with a token (Claude Code, Claude Desktop, HTTP API):

1. Open the OAuth Client you created
2. Click **Generate Token** and copy the **Access Token** — it is shown only once

For clients that connect via OAuth (ChatGPT and other web clients):

1. Open the OAuth Client you created
2. Click **Generate OTP** and copy the one-time password

Several people can use one OAuth Client. Generate a token or an OTP for each of them: an OTP works once and expires after 24 hours. Generating a token or an OTP does not affect the tokens issued before.

### Claude Code

Add to your project's `.mcp.json`:

```json
{
  "mcpServers": {
    "magento": {
      "type": "http",
      "url": "https://your-store.com/freento_mcp/index/index",
      "headers": {
        "Authorization": "Bearer YOUR_ACCESS_TOKEN"
      }
    }
  }
}
```

Then reconnect MCP in Claude Code:

```
/mcp
```

### Claude Desktop

Edit your Claude Desktop config (`~/.config/claude/claude_desktop_config.json` on Linux/Mac or `%APPDATA%\Claude\claude_desktop_config.json` on Windows):

```json
{
  "mcpServers": {
    "magento": {
      "type": "http",
      "url": "https://your-store.com/freento_mcp/index/index",
      "headers": {
        "Authorization": "Bearer YOUR_ACCESS_TOKEN"
      }
    }
  }
}
```

Restart Claude Desktop to apply changes.

### ChatGPT and Other Web Clients

For web-based AI tools that support OAuth 2.0:

1. Register your store's MCP endpoint: `https://your-store.com/freento_mcp/index/index`
2. Enter the **Client ID** and **Client Secret** from Step 2
3. When prompted to authorize, enter the **OTP** generated from the OAuth Client page. Each person enters an OTP of their own
4. Complete the OAuth authorization flow

### Manage Access Tokens

The **Access Tokens** section of the OAuth Client page lists the active tokens: whom each token was issued to, when it was created and last used. Tokens received through the OAuth authorization are listed together with the generated ones.

- **Revoke** — the AI client that uses the token loses access immediately
- **Revoke All** — revokes all tokens of the OAuth Client

Tokens stop working while the OAuth Client is disabled and are deleted together with it.

## Available Tools

Each tool supports flexible filtering, sorting, and pagination. Combined with AI, these capabilities become virtually unlimited — the AI can execute multiple queries, cross-reference data, group and aggregate results, and provide intelligent analysis.

**AI can:**
- Run multiple queries across different entities in one conversation
- Filter by any field using operators: `eq`, `neq`, `in`, `nin`, `like`, `nlike`, `gt`, `gte`, `lt`, `lte`
- Sort and paginate results
- Aggregate with `sum`, `count`, `avg`, `min`, `max`
- Group by field or time period (day, month)
- Combine and analyze data from multiple sources

### Sales Tools

| Tool | Description |
|------|-------------|
| `get_orders` | Query orders with filtering, pagination, and aggregation |
| `get_order_items` | Get order line items (products in orders) |
| `get_quotes` | Query shopping carts (active and abandoned) |
| `get_quote_items` | Get cart line items |
| `get_creditmemos` | Query credit memos |
| `get_invoices` | Query invoices |
| `get_shipments` | Query shipments |

### Marketing Tools

| Tool | Description |
|------|-------------|
| `get_cart_price_rules` | Query cart price rules |
| `get_catalog_price_rules` | Query catalog price rules |
| `get_coupons` | Query coupons |

### Catalog Tools

| Tool | Description |
|------|-------------|
| `get_products` | Query products with attribute filtering |
| `get_product_attributes` | Query product attributes |
| `get_product_attribute_options` | Query option values of a product attribute |
| `get_categories` | Query product categories |
| `get_product_prices` | Get product prices by customer group and website |
| `get_product_tier_prices` | Get tier price rules (quantity-based discounts) |
| `get_tax_rules` | Get tax rules and rates |
| `get_stock_single_stock` | Get inventory/stock levels |

### Customer Tools

| Tool | Description |
|------|-------------|
| `get_customers` | Query customer accounts |
| `get_customer_addresses` | Query customer addresses |

### Admin Tools

| Tool | Description |
|------|-------------|
| `get_admins` | List admin users and their roles |
| `get_locked_admins` | Find locked admin accounts (failed login attempts) |

### System Tools

| Tool | Description |
|------|-------------|
| `get_system_versions` | Get Magento, PHP, MySQL, Redis, OpenSearch versions |
| `get_stores` | Get store hierarchy (websites, store groups, store views) |

### Write Tools (MCP Write add-on)

All tools above are read-only. [Freento MCP Write](https://github.com/Freento/Magento-2-MCP-write) (`freento/module-mcp-write`, also on [Adobe Commerce Marketplace](https://commercemarketplace.adobe.com/freento-module-mcp-write.html)) is an add-on that lets AI assistants change store data:

- **Catalog** — create products, update attributes, prices, stock and category assignments
- **Sales** — add order comments, create shipments with tracking numbers, create offline credit memos
- **Customers** — update customer accounts

Write tools are registered in the same tool registry, so they use the same endpoint, OAuth clients, access tokens and ACL roles — no second connection is needed. They are disabled by default and support a dry run mode.

## Usage Examples

Once configured, you can ask your AI assistant questions in natural language:

### Orders & Sales

```
"How many orders were placed last month?"
"Show me the 10 most recent orders"
"Find all orders over $500 that are still processing"
"What's the total revenue by payment method this year?"
"List orders for customer john@example.com"
```

### Products & Inventory

```
"Show me out of stock products"
"Find products with SKU starting with 'ABC'"
"List products with less than 10 items in stock"
"Get all configurable products updated this week"
```

### Customers

```
"How many customers registered this month?"
"Find customer with email jane@example.com"
"List customers in the Wholesale group"
```

### System & Admin

```
"What PHP version is running?"
"Show me all admin users"
"Are there any locked admin accounts?"
"What search engine is configured?"
```

### Analytics & Reports

```
"Revenue by month for the last 12 months"
"Top 10 customers by total order value"
"Average order value by payment method"
"Order count by status"
```

### Advanced AI-Powered Analysis

The real power comes from combining data with AI reasoning. Ask complex business questions and get actionable insights:

**Customer Intelligence:**
```
"Analyze my top 10 customers from the last 6 months. Who are they,
what do they buy, and how can I increase sales?"
```

The AI will retrieve the data and provide analysis like:

> **Mike Johnson** — $4,250 total, 8 orders
> *Profile: Professional drummer buying cymbals and drumsticks every 5-6 weeks*
>
> Recommendation: Set up auto-replenishment for drumsticks, offer early access to new cymbal arrivals, consider a "drummer's loyalty" discount tier.

**Churn Prevention:**
```
"Find customers who were active but haven't ordered in 90 days.
What patterns do you see and how can I win them back?"
```

**Inventory Optimization:**
```
"Analyze sales velocity vs current stock levels.
What should I reorder and what's at risk of becoming dead stock?"
```

**Revenue Opportunities:**
```
"What patterns exist in high-value orders? How can I get more customers
to spend at that level?"
```

**Abandoned Cart Analysis:**
```
"Look at abandoned carts from this week. What are people leaving behind
and what might be causing it?"
```

This transforms your store data into strategic business intelligence — insights that would typically require hours with spreadsheets or a dedicated analyst.

## Filtering & Operators

All list tools support powerful filtering via the `filters` parameter.

### Filter Structure

```json
{
  "filters": {
    "field_name": { "operator": "value" }
  }
}
```

### Available Operators

| Operator | Description | Example |
|----------|-------------|---------|
| `eq` | Equals | `{"status": {"eq": "processing"}}` |
| `neq` | Not equals | `{"status": {"neq": "canceled"}}` |
| `in` | In list | `{"status": {"in": ["processing", "complete"]}}` |
| `nin` | Not in list | `{"status": {"nin": ["canceled", "closed"]}}` |
| `like` | SQL LIKE pattern | `{"email": {"like": "%@gmail.com"}}` |
| `nlike` | SQL NOT LIKE | `{"sku": {"nlike": "TEST%"}}` |
| `gt` | Greater than | `{"base_grand_total": {"gt": 100}}` |
| `gte` | Greater or equal | `{"qty": {"gte": 10}}` |
| `lt` | Less than | `{"created_at": {"lt": "2024-01-01"}}` |
| `lte` | Less or equal | `{"price": {"lte": 50}}` |

### Combining Filters

Multiple filters are combined with AND logic:

```json
{
  "filters": {
    "status": {"in": ["processing", "pending"]},
    "base_grand_total": {"gte": 100},
    "created_at": {"gte": "2024-01-01"}
  }
}
```

### Date Filtering

Use `YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS` format:

```json
{
  "filters": {
    "created_at": {"gte": "2024-01-01", "lt": "2024-02-01"}
  }
}
```

## Aggregation & Analytics

The `get_orders` tool supports aggregation for analytics:

### Parameters

| Parameter | Values | Description |
|-----------|--------|-------------|
| `aggregations[].function` | `count`, `sum`, `avg`, `min`, `max` | Aggregation function |
| `aggregations[].field` | `base_grand_total`, `total_qty_ordered`, `total_item_count` | Field to aggregate |
| `group_by` | `status`, `month`, `day`, `customer_email`, `store_id`, `payment_method` | Grouping |

### Examples

**Total order count:**
```json
{"aggregations": [{"function": "count"}]}
```

**Revenue by month:**
```json
{
  "aggregations": [{"function": "sum", "field": "base_grand_total"}],
  "group_by": ["month"]
}
```

**Average order value by payment method:**
```json
{
  "aggregations": [{"function": "avg", "field": "base_grand_total"}],
  "group_by": ["payment_method"]
}
```

**Top 10 customers by spending:**
```json
{
  "aggregations": [{"function": "sum", "field": "base_grand_total"}],
  "group_by": ["customer_email"],
  "filters": {
    "status": {"nin": ["canceled", "closed"]}
  },
  "limit": 10
}
```

## Troubleshooting

### Tools not appearing in AI assistant

1. Verify the module is enabled:
   ```bash
   php bin/magento module:status Freento_Mcp
   ```

2. Flush Magento cache:
   ```bash
   php bin/magento cache:flush
   ```

3. Reconnect MCP in your AI client (e.g., `/mcp` in Claude Code)

### "Invalid token" error

- Verify your access token is correct
- Check the OAuth Client is enabled in Magento Admin
- Generate a new token if the old one was revoked

### "Access denied" error

The ACL Role lacks required permissions. Edit the ACL Role in **Freento > Freento MCP > ACL Rules** and grant access to the necessary tools.

### Connection timeout

- Verify your Magento store is accessible from the internet
- Check firewall rules allow incoming connections
- For local development, use a tunnel service like ngrok

### Test the endpoint manually

```bash
curl -X POST https://your-store.com/freento_mcp/index/index \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

## Security

### Best Practices

1. **Use HTTPS** — Always use HTTPS in production to encrypt API communications

2. **Minimal Permissions** — Grant only the tools needed for your use case via ACL Roles

3. **Separate Clients** — Create separate OAuth Clients for different users/purposes

4. **Regular Audits** — Periodically review active clients and disable unused ones

5. **Token Rotation** — Regenerate access tokens periodically

6. **Anonymity Mode** — Enable anonymity mode in `Stores > Configuration > Freento > MCP > Privacy` to hide PII fields (emails, names) from MCP tool responses. Since AI assistants connecting via MCP are third-party services, it is recommended to enable this mode to prevent customer personal data from being transmitted externally unless explicitly needed.

7. **Excluded Product Attributes** — Select product attributes in `Stores > Configuration > Freento > MCP > Catalog > Excluded Product Attributes` to keep their values out of product data. Excluded attributes cannot be used for filtering in `get_products`, are not returned in product data and are not listed by `get_product_attributes`. Other tools are not affected: for example, prices are still returned by `get_product_prices` and `get_product_tier_prices`.

### Token Security

- Never commit tokens to version control
- Use environment variables or secure secret management
- Rotate tokens periodically
- Revoke tokens immediately if compromised: **Revoke** in the **Access Tokens** section of the OAuth Client page

## Support

**Contact:** [https://freento.com/contact](https://freento.com/contact)

## License

MIT License.
