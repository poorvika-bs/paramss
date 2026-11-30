# 🪔 PARAMS – Indian Handicraft Marketplace

> **Preserving Indian Heritage. Empowering Local Artisans. Connecting Tradition with Technology.**

## 📖 About the Project

**PARAMS** is an Indian handicraft marketplace designed to promote traditional Indian arts and crafts by providing artisans with a digital platform to showcase and sell their handmade products.

The platform aims to bridge the gap between talented local artisans and customers by bringing authentic Indian handicrafts into the digital marketplace.

PARAMS focuses on supporting traditional craftsmanship, encouraging local entrepreneurship, and making India's rich cultural heritage accessible to a wider audience.

## 🎯 Objectives

- Promote traditional Indian handicrafts and cultural heritage.
- Provide local artisans with an online platform to showcase their products.
- Connect artisans directly with potential customers.
- Improve the accessibility and visibility of handmade products.
- Encourage digital transformation in the handicraft industry.
- Support and preserve India's traditional art forms.

## ✨ Key Features

The platform is being developed with the following core areas:

- **Digital Marketplace:** A platform for discovering Indian handicraft products.
- **Artisan Empowerment:** Opportunities for artisans to showcase their craftsmanship.
- **Product Showcase:** Display handicrafts with relevant product information and images.
- **User-Friendly Interface:** Responsive and intuitive website design.
- **Database Integration:** Structured data management using Supabase and PostgreSQL.
- **Modern Web Architecture:** Built using Next.js, React, and TypeScript.

## 🛠️ Technology Stack

| Technology | Purpose |
|---|---|
| Next.js | Frontend framework |
| React.js | User interface development |
| TypeScript | Type-safe development |
| Tailwind CSS | Styling and responsive design |
| Supabase | Backend services |
| PostgreSQL | Database management |
| Git & GitHub | Version control |
| VS Code | Development environment |

## 📂 Project Structure

```text
paramss/
│
├── app/                 # Next.js application pages
├── components/          # Reusable UI components
├── public/              # Static assets and images
├── lib/                 # Utility functions and configurations
├── supabase/            # Supabase-related files (if configured)
├── package.json         # Project dependencies
├── package-lock.json    # Dependency lock file
├── next.config.ts       # Next.js configuration
├── tsconfig.json        # TypeScript configuration
└── README.md            # Project documentation
```

*Note: The structure above is illustrative; update it to match the actual repository.*

## ⚙️ Installation and Setup

Follow these steps to run PARAMS locally.

### 1. Clone the Repository

```bash
git clone https://github.com/poorvika-bs/paramss.git
```

### 2. Navigate to the Project Directory

```bash
cd paramss
```

### 3. Install Dependencies

```bash
npm install
```

### 4. Configure Environment Variables

Create a `.env.local` file in the root directory and add your Supabase configuration:

```env
NEXT_PUBLIC_SUPABASE_URL=your_supabase_project_url
NEXT_PUBLIC_SUPABASE_ANON_KEY=your_supabase_anon_key
```

Replace the placeholder values with your actual Supabase project credentials. Use the variable names expected by your application.

**Important:** Never upload secret keys or sensitive credentials to GitHub.

### 5. Run the Development Server

```bash
npm run dev
```

### 6. Open in Browser

Visit:

```text
http://localhost:3000
```

## 🌱 Project Vision

PARAMS envisions a future where traditional Indian artisans can reach customers beyond geographical boundaries.

By combining India's rich handicraft traditions with modern web technologies, the platform aims to create opportunities for artisans while helping preserve the country's cultural identity.

## 🚀 Future Enhancements

- Secure online payment integration.
- Advanced product search and filtering.
- Artisan registration and dedicated dashboards.
- Order tracking and management.
- Customer reviews and ratings.
- Multilingual support.
- Enhanced product recommendations.
- Improved accessibility and mobile experience.

## 👩‍💻 Development

This project is developed using modern web technologies with a focus on scalability, maintainability, and user experience.

## 📜 License

This project is currently developed for educational and development purposes. Licensing terms can be added as the project progresses.

---

**PARAMS – Celebrating Indian Handicrafts, Empowering Artisans. 🇮🇳**

*Made with ❤️ to preserve India's artistic heritage.*
