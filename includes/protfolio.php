<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bibek Pathak | Elite UI/UX Designer & Graphics Architect</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Playfair+Display:ital,wght@0,600;0,700;1,400&display=swap" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-color: #02040a;
            --card-bg: rgba(13, 19, 33, 0.7);
            --card-border: rgba(244, 63, 94, 0.18);
            --primary: #f43f5e; 
            --primary-light: #fb7185;
            --gold: #f59e0b;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --glow-gradient: linear-gradient(135deg, #f43f5e 0%, #fb7185 50%, #f59e0b 100%);
            --glass-shadow: 0 30px 60px rgba(0, 0, 0, 0.6);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Plus Jakarta Sans', sans-serif;
            scroll-behavior: smooth;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-main);
            line-height: 1.8;
            overflow-x: hidden;
            position: relative;
        }

        /* Luxurious Ambient Glow System */
        .ambient-glow {
            position: fixed;
            border-radius: 50%;
            filter: blur(140px);
            opacity: 0.25;
            z-index: -2;
            pointer-events: none;
        }

        .glow-1 {
            width: 600px;
            height: 600px;
            background: #f43f5e;
            top: -15%;
            left: -10%;
        }

        .glow-2 {
            width: 700px;
            height: 700px;
            background: #f59e0b;
            bottom: -20%;
            right: -10%;
        }

        /* Live Floating Hearts Animation */
        .love-bg-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: -1;
            pointer-events: none;
        }

        .floating-heart {
            position: absolute;
            color: rgba(244, 63, 94, 0.12);
            animation: floatUp 14s infinite linear;
            font-size: var(--size, 20px);
            bottom: -50px;
        }

        @keyframes floatUp {
            0% { transform: translateY(0) rotate(0deg) scale(0.8); opacity: 0; }
            20% { opacity: 0.5; }
            80% { opacity: 0.5; }
            100% { transform: translateY(-110vh) rotate(360deg) scale(1.2); opacity: 0; }
        }

        /* Elite Sticky Header */
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 22px 8%;
            background: rgba(2, 4, 10, 0.85);
            backdrop-filter: blur(20px);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }

        .logo {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 10px;
            letter-spacing: -0.5px;
        }

        .logo i {
            color: var(--primary);
            filter: drop-shadow(0 0 10px var(--primary));
        }

        .logo span {
            background: var(--glow-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        nav {
            display: flex;
            gap: 30px;
            align-items: center;
        }

        nav a {
            color: var(--text-muted);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }

        nav a:hover {
            color: var(--primary-light);
            text-shadow: 0 0 15px rgba(244, 63, 94, 0.5);
        }

        .nav-cta {
            background: rgba(244, 63, 94, 0.1);
            border: 1px solid rgba(244, 63, 94, 0.3);
            padding: 10px 22px;
            border-radius: 50px;
            color: var(--primary-light) !important;
            font-weight: 600 !important;
            box-shadow: 0 0 20px rgba(244, 63, 94, 0.1);
            transition: all 0.3s ease;
        }

        .nav-cta:hover {
            background: var(--glow-gradient);
            color: #fff !important;
            border-color: transparent;
            box-shadow: 0 0 30px rgba(244, 63, 94, 0.4);
        }

        /* Hero Section with Fixed Profile Display */
        .hero {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            min-height: 100vh;
            padding: 160px 20px 80px 20px;
            position: relative;
        }

        .profile-container {
            position: relative;
            width: 220px;
            height: 220px;
            margin-bottom: 35px;
            border-radius: 50%;
            overflow: hidden; /* Ensures image stays strictly inside the circular boundary */
            border: 6px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 20px 50px rgba(244, 63, 94, 0.4), 0 0 40px rgba(245, 158, 11, 0.25);
        }

        .profile-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            display: block;
            transition: transform 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        .profile-container::before {
            content: '';
            position: absolute;
            inset: -8px;
            border-radius: 50%;
            background: var(--glow-gradient);
            z-index: -1;
            animation: rotateGlow 8s linear infinite;
        }

        @keyframes rotateGlow {
            0% { filter: hue-rotate(0deg); }
            100% { filter: hue-rotate(360deg); }
        }

        .profile-container:hover .profile-img {
            transform: scale(1.08);
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: rgba(245, 158, 11, 0.08);
            color: var(--gold);
            padding: 9px 22px;
            border-radius: 50px;
            font-size: 0.88rem;
            font-weight: 700;
            margin-bottom: 25px;
            border: 1px solid rgba(245, 158, 11, 0.25);
            box-shadow: 0 0 25px rgba(245, 158, 11, 0.1);
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            background-color: var(--gold);
            border-radius: 50%;
            box-shadow: 0 0 12px var(--gold);
            animation: pulseDot 2s infinite;
        }

        @keyframes pulseDot {
            0% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.4; transform: scale(1.5); }
            100% { opacity: 1; transform: scale(1); }
        }

        .hero h1 {
            font-size: clamp(3rem, 6.5vw, 5.2rem);
            font-weight: 800;
            margin-bottom: 20px;
            letter-spacing: -1.5px;
            line-height: 1.12;
        }

        .hero h1 span {
            background: var(--glow-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .hero p {
            font-size: clamp(1.05rem, 2vw, 1.25rem);
            color: var(--text-muted);
            max-width: 720px;
            margin-bottom: 35px;
            font-weight: 400;
        }

        /* Social Icons */
        .social-icons {
            display: flex;
            gap: 15px;
            margin-bottom: 40px;
        }

        .social-icons a {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 50px;
            height: 50px;
            border-radius: 14px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            color: var(--text-main);
            font-size: 1.2rem;
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            backdrop-filter: blur(10px);
        }

        .social-icons a:hover {
            background: var(--glow-gradient);
            color: #ffffff;
            border-color: transparent;
            transform: translateY(-6px) scale(1.08);
            box-shadow: 0 15px 35px rgba(244, 63, 94, 0.4);
        }

        .hero-btns {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
            justify-content: center;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            background: var(--glow-gradient);
            color: #ffffff;
            padding: 16px 34px;
            border-radius: 16px;
            text-decoration: none;
            font-weight: 700;
            font-size: 1rem;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(244, 63, 94, 0.3);
        }

        .btn:hover {
            transform: translateY(-4px);
            box-shadow: 0 15px 40px rgba(244, 63, 94, 0.5);
        }

        .btn-outline {
            background: rgba(255, 255, 255, 0.03);
            color: var(--text-main);
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: none;
        }

        .btn-outline:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: var(--primary);
            color: var(--primary-light);
            box-shadow: 0 8px 25px rgba(244, 63, 94, 0.2);
        }

        .whatsapp-btn {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            box-shadow: 0 10px 30px rgba(34, 197, 94, 0.3);
        }

        .whatsapp-btn:hover {
            box-shadow: 0 15px 40px rgba(34, 197, 94, 0.5);
        }

        /* Sections */
        section {
            padding: 130px 8%;
            position: relative;
        }

        .section-title {
            text-align: center;
            font-size: 2.8rem;
            font-weight: 800;
            margin-bottom: 12px;
            letter-spacing: -0.5px;
        }

        .section-subtitle {
            text-align: center;
            color: var(--text-muted);
            margin-bottom: 70px;
            font-size: 1.15rem;
        }

        /* About Section */
        .about-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 30px;
            padding: 65px;
            backdrop-filter: blur(25px);
            max-width: 950px;
            margin: 0 auto;
            text-align: center;
            box-shadow: var(--glass-shadow);
        }

        .about-card p {
            color: var(--text-muted);
            font-size: 1.2rem;
            margin-bottom: 40px;
            line-height: 1.9;
        }

        .skills-grid {
            display: flex;
            justify-content: center;
            gap: 14px;
            flex-wrap: wrap;
        }

        .skill-tag {
            background: rgba(244, 63, 94, 0.06);
            border: 1px solid rgba(244, 63, 94, 0.22);
            padding: 11px 22px;
            border-radius: 50px;
            font-size: 0.92rem;
            font-weight: 600;
            color: var(--primary-light);
            transition: all 0.3s ease;
        }

        .skill-tag:hover {
            background: rgba(244, 63, 94, 0.18);
            border-color: var(--primary);
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(244, 63, 94, 0.2);
        }

        /* Graphics & UI Grid */
        .graphics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 30px;
        }

        .graphic-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 26px;
            padding: 40px;
            transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
            backdrop-filter: blur(25px);
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.4);
        }

        .graphic-card:hover {
            transform: translateY(-10px);
            border-color: rgba(244, 63, 94, 0.5);
            box-shadow: 0 25px 50px rgba(244, 63, 94, 0.2);
        }

        .graphic-icon {
            width: 65px;
            height: 65px;
            border-radius: 18px;
            background: rgba(244, 63, 94, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            color: var(--primary-light);
            margin-bottom: 25px;
            border: 1px solid rgba(244, 63, 94, 0.25);
            box-shadow: 0 0 20px rgba(244, 63, 94, 0.1);
        }

        .graphic-card h3 {
            font-size: 1.4rem;
            margin-bottom: 12px;
            font-weight: 700;
        }

        .graphic-card p {
            color: var(--text-muted);
            font-size: 0.98rem;
            margin-bottom: 25px;
        }

        /* Featured Projects Grid */
        .project-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 35px;
        }

        .project-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 28px;
            padding: 45px;
            transition: all 0.4s ease;
            backdrop-filter: blur(25px);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.4);
        }

        .project-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--glow-gradient);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .project-card:hover {
            transform: translateY(-10px);
            border-color: rgba(244, 63, 94, 0.5);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.7);
        }

        .project-card:hover::before {
            opacity: 1;
        }

        .project-card h3 {
            font-size: 1.6rem;
            margin-bottom: 15px;
            font-weight: 700;
        }

        .project-card p {
            color: var(--text-muted);
            margin-bottom: 35px;
            font-size: 1.05rem;
        }

        /* Contact Section */
        .contact-container {
            max-width: 800px;
            margin: 0 auto;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 35px;
            padding: 65px;
            backdrop-filter: blur(25px);
            box-shadow: var(--glass-shadow);
        }

        .contact-info-boxes {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px;
            margin-bottom: 45px;
        }

        .info-box {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--card-border);
            padding: 26px;
            border-radius: 20px;
            text-align: center;
            transition: all 0.3s ease;
        }

        .info-box:hover {
            border-color: rgba(244, 63, 94, 0.4);
            transform: translateY(-3px);
        }

        .info-box i {
            font-size: 1.6rem;
            background: var(--glow-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 12px;
        }

        .info-box h4 {
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 1.5px;
        }

        .info-box p {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-main);
            word-break: break-all;
        }

        .contact-form {
            display: flex;
            flex-direction: column;
            gap: 22px;
        }

        .form-group input, .form-group textarea {
            width: 100%;
            padding: 20px;
            border-radius: 16px;
            border: 1px solid var(--card-border);
            background: rgba(2, 4, 10, 0.8);
            color: var(--text-main);
            font-size: 1.05rem;
            outline: none;
            transition: all 0.3s ease;
        }

        .form-group input:focus, .form-group textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 25px rgba(244, 63, 94, 0.2);
        }

        .form-group textarea {
            resize: vertical;
            height: 150px;
        }

        .contact-actions {
            display: flex;
            gap: 18px;
            margin-top: 10px;
            flex-wrap: wrap;
        }

        .contact-actions .btn {
            flex: 1;
            justify-content: center;
        }

        /* Footer */
        footer {
            background: rgba(2, 4, 10, 0.98);
            border-top: 1px solid rgba(255, 255, 255, 0.06);
            padding: 70px 8% 35px 8%;
            color: var(--text-muted);
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 50px;
            margin-bottom: 50px;
        }

        .footer-col h3 {
            color: var(--text-main);
            font-size: 1.3rem;
            margin-bottom: 22px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .footer-col p {
            font-size: 0.98rem;
            margin-bottom: 15px;
            line-height: 1.7;
        }

        .footer-links {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .footer-links a {
            color: var(--text-muted);
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .footer-links a:hover {
            color: var(--primary-light);
            padding-left: 5px;
        }

        .footer-bottom {
            text-align: center;
            padding-top: 30px;
            border-top: 1px solid rgba(255, 255, 255, 0.04);
            font-size: 0.92rem;
            color: var(--text-muted);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(25px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .hero, section {
            animation: fadeIn 0.9s cubic-bezier(0.165, 0.84, 0.44, 1) forwards;
        }
    </style>
</head>
<body>

    <!-- Ambient Glow Background -->
    <div class="ambient-glow glow-1"></div>
    <div class="ambient-glow glow-2"></div>

    <!-- Live Floating Hearts Animation -->
    <div class="love-bg-container" id="loveBg"></div>

    <!-- Elite Sticky Header -->
    <header>
        <div class="logo">
            <i class="fa-solid fa-gem"></i> Bibek<span>.Pathak</span>
        </div>
        <nav>
            <a href="#home">Home</a>
            <a href="#about">About</a>
            <a href="#graphics">UI & Graphics</a>
            <a href="#projects">Projects</a>
            <a href="#contact" class="nav-cta">Initiate Project</a>
        </nav>
    </header>

    <!-- Hero Section with Corrected Visible Photo -->
    <section id="home" class="hero">
        <div class="profile-container">
            <img src="ss.png" alt="Bibek Pathak" class="profile-img">
        </div>

        <div class="hero-badge">
            <span class="status-dot"></span> Master UI/UX & Graphics Architect ✨
        </div>
        <h1>Architecting Elite <span>Digital Experiences</span></h1>
        <p>Bespoke UI/UX interfaces, high-end design systems, and immaculate graphic direction crafted with unmatched precision and aesthetic passion.</p>
        
        <div class="social-icons">
            <a href="https://www.instagram.com/cric.bbk_/" target="_blank" title="Instagram"><i class="fa-brands fa-instagram"></i></a>
            <a href="https://www.facebook.com/rcbian.bbk18" target="_blank" title="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
            <a href="https://www.tiktok.com/@favqrm" target="_blank" title="TikTok"><i class="fa-brands fa-tiktok"></i></a>
            <a href="https://github.com/rcbianbbk" target="_blank" title="GitHub"><i class="fa-brands fa-github"></i></a>
            <a href="https://x.com/rcbianbbk" target="_blank" title="X (Twitter)"><i class="fa-brands fa-x-twitter"></i></a>
        </div>

        <div class="hero-btns">
            <a href="#contact" class="btn"><i class="fa-solid fa-paper-plane"></i> Let's Collaborate</a>
            <a href="#graphics" class="btn btn-outline"><i class="fa-solid fa-wand-magic-sparkles"></i> Explore Portfolio</a>
        </div>
    </section>

    <!-- About Section -->
    <section id="about">
        <h2 class="section-title">The Philosophy</h2>
        <p class="section-subtitle">Excellence in every pixel and interaction</p>
        <div class="about-card">
            <p>
                As a visionary UI/UX designer and graphics creator, my commitment is to transform complex problems into graceful, intuitive, and luxurious digital solutions. Every layout, vector, and interface is thoughtfully engineered to deliver maximum engagement and breathtaking visual harmony.
            </p>
            <div class="skills-grid">
                <span class="skill-tag">Advanced UI/UX Architecture</span>
                <span class="skill-tag">Figma & Prototyping</span>
                <span class="skill-tag">Executive Brand Identity</span>
                <span class="skill-tag">High-End Vector Art</span>
                <span class="skill-tag">Responsive Web Design</span>
                <span class="skill-tag">Visual Storytelling</span>
            </div>
        </div>
    </section>

    <!-- UI & Graphics Section -->
    <section id="graphics">
        <h2 class="section-title">UI Design & Graphics Suite</h2>
        <p class="section-subtitle">Comprehensive artistic disciplines and technical services</p>
        <div class="graphics-grid">
            <div class="graphic-card">
                <div>
                    <div class="graphic-icon"><i class="fa-solid fa-mobile-screen"></i></div>
                    <h3>Mobile App Interfaces</h3>
                    <p>Designing sophisticated iOS & Android applications with flawless user journeys, micro-interactions, and premium layouts.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.88rem; align-self: flex-start;">Inquire Service</a>
            </div>
            <div class="graphic-card">
                <div>
                    <div class="graphic-icon"><i class="fa-solid fa-chart-pie"></i></div>
                    <h3>SaaS & Dashboards UI</h3>
                    <p>Building data-dense, clean, and futuristic administration interfaces designed for ultimate usability and modern appeal.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.88rem; align-self: flex-start;">Inquire Service</a>
            </div>
            <div class="graphic-card">
                <div>
                    <div class="graphic-icon"><i class="fa-solid fa-pen-nib"></i></div>
                    <h3>Vector & Brand Logos</h3>
                    <p>Crafting timeless logomarks, comprehensive typography standards, and exclusive brand identities that command attention.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.88rem; align-self: flex-start;">Inquire Service</a>
            </div>
            <div class="graphic-card">
                <div>
                    <div class="graphic-icon"><i class="fa-solid fa-layer-group"></i></div>
                    <h3>Wireframing & Prototyping</h3>
                    <p>Translating initial concepts into interactive, high-fidelity prototypes to test and validate user experiences seamlessly.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.88rem; align-self: flex-start;">Inquire Service</a>
            </div>
            <div class="graphic-card">
                <div>
                    <div class="graphic-icon"><i class="fa-solid fa-panorama"></i></div>
                    <h3>High-End Graphics</h3>
                    <p>Producing exquisite promotional banners, social content, and visual assets tailored with refined lighting and love palettes.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.88rem; align-self: flex-start;">Inquire Service</a>
            </div>
            <div class="graphic-card">
                <div>
                    <div class="graphic-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></div>
                    <h3>Design System Direction</h3>
                    <p>Establishing unified design language systems, reusable components, and global styles for enterprise-grade consistency.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 8px 16px; font-size: 0.88rem; align-self: flex-start;">Inquire Service</a>
            </div>
        </div>
    </section>

    <!-- Featured Projects Section -->
    <section id="projects">
        <h2 class="section-title">Selected Works</h2>
        <p class="section-subtitle">A showcase of prestige digital accomplishments</p>
        <div class="project-grid">
            <div class="project-card">
                <div>
                    <h3>Aura Luxury E-Commerce</h3>
                    <p>An elite online retail experience featuring immersive product galleries, fluid checkout flows, and minimalist elegance.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 10px 20px; font-size: 0.9rem; align-self: flex-start;">Request Case Study <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="project-card">
                <div>
                    <h3>Vanguard Fintech Platform</h3>
                    <p>A next-generation banking portal combining secure transaction design, rich financial analytics, and dark aesthetic grace.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 10px 20px; font-size: 0.9rem; align-self: flex-start;">Request Case Study <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="project-card">
                <div>
                    <h3>Nexus Brand Reimagination</h3>
                    <p>Comprehensive identity overhaul including custom typography, iconographies, and scalable enterprise marketing assets.</p>
                </div>
                <a href="#contact" class="btn btn-outline" style="padding: 10px 20px; font-size: 0.9rem; align-self: flex-start;">Request Case Study <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
    <section id="contact">
        <h2 class="section-title">Initiate Dialogue</h2>
        <p class="section-subtitle">Let's build an iconic legacy together</p>
        
        <div class="contact-container">
            <div class="contact-info-boxes">
                <div class="info-box">
                    <i class="fa-solid fa-envelope"></i>
                    <h4>Direct Mail</h4>
                    <p>rcbian.bbk@gmail.com</p>
                </div>
                <div class="info-box">
                    <i class="fa-solid fa-phone"></i>
                    <h4>Direct Line</h4>
                    <p>+977 9816811009</p>
                </div>
            </div>

            <form action="https://formspree.io/f/YOUR_UNIQUE_ID" method="POST" class="contact-form">
                <div class="form-group">
                    <input type="text" name="name" placeholder="Full Name" required>
                </div>
                <div class="form-group">
                    <input type="email" name="email" placeholder="Email Address" required>
                </div>
                <div class="form-group">
                    <textarea name="message" placeholder="Describe your project vision..." required></textarea>
                </div>
                <div class="contact-actions">
                    <button type="submit" class="btn"><i class="fa-solid fa-paper-plane"></i> Send Inquiry</button>
                    <a href="https://wa.me/9779816811009?text=Hi%20Bibek,%20I%20saw%20your%20luxurious%20portfolio%20and%20wish%20to%20collaborate!" target="_blank" class="btn whatsapp-btn"><i class="fa-brands fa-whatsapp"></i> WhatsApp Chat</a>
                </div>
            </form>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="footer-content">
            <div class="footer-col">
                <h3>Bibek Pathak</h3>
                <p>Elite UI/UX Designer & Graphics Architect dedicated to engineering world-class visual identities and immersive digital environments.</p>
            </div>
            <div class="footer-col">
                <h3>Navigation</h3>
                <ul class="footer-links">
                    <li><a href="#home">Home Base</a></li>
                    <li><a href="#about">Philosophy</a></li>
                    <li><a href="#graphics">UI & Graphics Suite</a></li>
                    <li><a href="#projects">Selected Works</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h3>Concierge Contact</h3>
                <p>Email: rcbian.bbk@gmail.com</p>
                <p>Phone: +977 9816811009</p>
                <p>Location: Nepal</p>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; 2026 Bibek Pathak. All rights reserved. Designed with elite precision and love ❤️</p>
        </div>
    </footer>

    <!-- JavaScript for Floating Hearts Animation -->
    <script>
        const loveBg = document.getElementById('loveBg');

        function createFloatingHeart() {
            const heart = document.createElement('i');
            heart.className = 'fa-solid fa-heart floating-heart';
            
            const randomX = Math.random() * window.innerWidth;
            const randomSize = Math.floor(Math.random() * 16) + 16; 
            const randomDuration = Math.random() * 6 + 10; 
            const randomDelay = Math.random() * 5;

            heart.style.left = randomX + 'px';
            heart.style.setProperty('--size', randomSize + 'px');
            heart.style.animationDuration = randomDuration + 's';
            heart.style.animationDelay = randomDelay + 's';

            loveBg.appendChild(heart);

            setTimeout(() => {
                heart.remove();
            }, (randomDuration + randomDelay) * 1000);
        }

        for (let i = 0; i < 18; i++) {
            createFloatingHeart();
        }

        setInterval(createFloatingHeart, 750);
    </script>

</body>
</html>