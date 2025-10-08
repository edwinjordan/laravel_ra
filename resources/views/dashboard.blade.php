<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - {{ config('app.name') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>

<body class="bg-gray-50">
    <!-- Navigation -->
    <nav class="bg-white shadow-sm border-b">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <div class="flex-shrink-0 flex items-center">
                        <div class="h-8 w-8 bg-indigo-600 rounded-lg flex items-center justify-center">
                            <i class="fas fa-shield-alt text-white"></i>
                        </div>
                        <span class="ml-2 text-xl font-semibold text-gray-900">{{ config('app.name') }}</span>
                    </div>
                </div>

                <!-- User menu -->
                <div class="flex items-center space-x-4">
                    <div class="flex items-center space-x-2">
                        <div class="h-8 w-8 bg-indigo-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-indigo-600"></i>
                        </div>
                        <span class="text-sm font-medium text-gray-700">
                            @if(isset($sessionData['user_data']['name']))
                                {{ $sessionData['user_data']['name'] }}
                            @elseif(isset($sessionData['user_data']['email']))
                                {{ $sessionData['user_data']['email'] }}
                            @else
                                User
                            @endif
                        </span>
                    </div>
                    
                    <form method="POST" action="{{ route('logout_app') }}" class="inline">
                        @csrf
                        <button type="submit" 
                                class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <i class="fas fa-sign-out-alt mr-1"></i>
                            Logout
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Welcome Section -->
            <div class="bg-white overflow-hidden shadow-sm rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <div class="flex items-center">
                        <div class="h-12 w-12 bg-green-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <h1 class="text-2xl font-bold text-gray-900">Selamat datang,!</h1>
                            <p class="text-gray-600">Anda berhasil login menggunakan Zitadel OAuth</p>
                            <!-- @if(session('login_success'))
                                <p class="text-sm text-green-600 mt-1">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    {{ session('user_name') ? 'Login sebagai: ' . session('user_name') : 'Login berhasil!' }}
                                </p>
                            @endif -->
                        </div>
                    </div>
                </div>
            </div>

            <!-- Session Data Section -->
            @if(isset($sessionData) && $sessionData['is_valid'])
            <div class="bg-white overflow-hidden shadow-sm rounded-lg mb-6">
                <div class="p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">
                        <i class="fas fa-user-circle mr-2"></i>
                        Informasi Session 
                        @if($provider === 'google')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                <svg class="w-3 h-3 mr-1" viewBox="0 0 24 24">
                                    <path fill="currentColor" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                    <path fill="currentColor" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                    <path fill="currentColor" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                    <path fill="currentColor" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                                </svg>
                                Google
                            </span>
                        @elseif($provider === 'zitadel')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
                                <i class="fas fa-shield-alt mr-1"></i>
                                Zitadel
                            </span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                <i class="fas fa-question mr-1"></i>
                                {{ ucfirst($provider) }}
                            </span>
                        @endif
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- User Info -->
                        <div class="bg-blue-50 p-4 rounded-lg">
                            <h3 class="font-medium text-blue-900 mb-3">
                                Data User 
                                @if($provider === 'google')
                                    (via Google OAuth2)
                                @elseif($provider === 'zitadel')
                                    (via Zitadel OIDC)
                                @else
                                    (via {{ ucfirst($provider) }})
                                @endif
                            </h3>
                          
                            <div class="space-y-2 text-sm">
                                @if(isset($sessionData['user_data']['name']) && $sessionData['user_data']['name'])
                                    <div><strong>Name:</strong> {{ $sessionData['user_data']['name'] }}</div>
                                @endif
                                @if(isset($sessionData['user_data']['email']) && $sessionData['user_data']['email'])
                                    <div><strong>Email:</strong> {{ $sessionData['user_data']['email'] }}</div>
                                @endif
    
                                @if(isset($sessionData['user_data']['id']) && $sessionData['user_data']['id'])
                                    <div><strong>User ID:</strong> {{ $sessionData['user_data']['id'] }}</div>
                                @endif
                                
                                <div><strong>Login Provider:</strong> 
                                    @if($provider === 'google')
                                        <span class="text-red-600 font-medium">Google OAuth2</span>
                                    @elseif($provider === 'zitadel')
                                        <span class="text-indigo-600 font-medium">Zitadel OIDC</span>
                                    @else
                                        <span class="text-blue-600 font-medium">{{ ucfirst($provider) }}</span>
                                    @endif
                                </div>
                                
                                @if(isset($sessionData['protocol']))
                                    <div><strong>Protocol:</strong> {{ strtoupper($sessionData['protocol']) }}</div>
                                @endif
                            </div>
                        </div>

                        <!-- Session Status -->
                        <div class="bg-green-50 p-4 rounded-lg">
                            <h3 class="font-medium text-green-900 mb-3">Session Status</h3>
                            <div class="space-y-2 text-sm">
                                <div><strong>Session Valid:</strong> 
                                    <span class="text-green-700">{{ $sessionData['is_valid'] ? '✓ Valid' : '✗ Invalid' }}</span>
                                </div>
                                <div><strong>Access Token:</strong> 
                                    <span class="text-green-700">{{ session('access_token') ? '✓ Present' : '✗ Missing' }}</span>
                                </div>
                                <div><strong>Refresh Token:</strong> 
                                    <span class="text-green-700">{{ session('refresh_token') ? '✓ Present' : '✗ Missing' }}</span>
                                </div>
                                <div><strong>Token Status:</strong> 
                                    @if(isset($sessionData['is_token_expired']))
                                        <span class="{{ $sessionData['is_token_expired'] ? 'text-red-700' : 'text-green-700' }}">
                                            {{ $sessionData['is_token_expired'] ? '⚠ Expired' : '✓ Valid' }}
                                        </span>
                                    @else
                                        <span class="text-gray-700">Unknown</span>
                                    @endif
                                </div>
                                @if(isset($sessionData['token_expires_at']))
                                    <div><strong>Expires At:</strong> 
                                        <span class="text-gray-600">{{ date('Y-m-d H:i:s', $sessionData['token_expires_at']) }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Login Time Info -->
                        <div class="bg-yellow-50 p-4 rounded-lg md:col-span-2">
                            <h3 class="font-medium text-yellow-900 mb-3">Login Information</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                             
                            </div>
                        </div>
                    </div>

                    <!-- Session Actions -->
                    <div class="mt-6 flex flex-wrap gap-4">
                        <a href="" 
                           class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 transition-colors">
                            <i class="fas fa-info-circle mr-2"></i>
                            View Full Session Data
                        </a>
                        
                      
                    </div>
                </div>
            </div>
            @else
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-500 mr-2"></i>
                    <span class="text-red-700">No valid Zitadel session found. Please login first.</span>
                </div>
            </div>
            @endif

            <!-- Stats Grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <!-- Login Info -->
                <div class="bg-white overflow-hidden shadow-sm rounded-lg">
                    <div class="p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="h-8 w-8 bg-blue-100 rounded-md flex items-center justify-center">
                                    <i class="fas fa-user text-blue-600"></i>
                                </div>
                            </div>
                            <div class="ml-4">
                                <dt class="text-sm font-medium text-gray-500 truncate">Email</dt>
                                <dd class="text-lg font-medium text-gray-900"></dd>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Status -->
                <div class="bg-white overflow-hidden shadow-sm rounded-lg">
                    <div class="p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="h-8 w-8 bg-green-100 rounded-md flex items-center justify-center">
                                    <i class="fas fa-shield-check text-green-600"></i>
                                </div>
                            </div>
                            <div class="ml-4">
                                <dt class="text-sm font-medium text-gray-500 truncate">Status</dt>
                                <dd class="text-lg font-medium text-green-600">Authenticated</dd>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Login Time -->
                <div class="bg-white overflow-hidden shadow-sm rounded-lg">
                    <div class="p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="h-8 w-8 bg-purple-100 rounded-md flex items-center justify-center">
                                    <i class="fas fa-clock text-purple-600"></i>
                                </div>
                            </div>
                            <div class="ml-4">
                                <dt class="text-sm font-medium text-gray-500 truncate">Login Time</dt>
                                <dd class="text-lg font-medium text-gray-900">{{ now()->format('H:i') }}</dd>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Features Section -->
            <div class="bg-white overflow-hidden shadow-sm rounded-lg">
                <div class="p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Fitur Aplikasi</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="flex items-start space-x-3 p-4 bg-gray-50 rounded-lg">
                            <div class="flex-shrink-0">
                                <i class="fas fa-lock text-indigo-600"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-medium text-gray-900">OAuth 2.0 Authentication</h3>
                                <p class="text-sm text-gray-600">Autentikasi aman menggunakan protokol OAuth 2.0</p>
                            </div>
                        </div>

                        <div class="flex items-start space-x-3 p-4 bg-gray-50 rounded-lg">
                            <div class="flex-shrink-0">
                                <i class="fas fa-cloud text-indigo-600"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-medium text-gray-900">Zitadel Integration</h3>
                                <p class="text-sm text-gray-600">Terintegrasi dengan platform Zitadel</p>
                            </div>
                        </div>

                        <div class="flex items-start space-x-3 p-4 bg-gray-50 rounded-lg">
                            <div class="flex-shrink-0">
                                <i class="fas fa-users text-indigo-600"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-medium text-gray-900">User Management</h3>
                                <p class="text-sm text-gray-600">Manajemen pengguna otomatis</p>
                            </div>
                        </div>

                        <div class="flex items-start space-x-3 p-4 bg-gray-50 rounded-lg">
                            <div class="flex-shrink-0">
                                <i class="fas fa-cog text-indigo-600"></i>
                            </div>
                            <div>
                                <h3 class="text-sm font-medium text-gray-900">Laravel Framework</h3>
                                <p class="text-sm text-gray-600">Dibangun dengan Laravel yang powerful</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>