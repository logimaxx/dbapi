<?php

class Utilities
{
    /**
     * @param $ip
     * @param $ranges
     * @return bool
     */
    function find_cidr($ip, $ranges)
    {
        if (!is_array($ranges)) {
            return false;
        }
        foreach ($ranges as $range) {
            if ($this->ip_in_cidr($ip, $range)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if an IP address is within a CIDR range
     * @param string $ip IP address to check
     * @param string $cidr CIDR notation (e.g., "192.168.1.0/24")
     * @return bool
     */
    function ip_in_cidr($ip, $cidr)
    {
        // Validate input
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        
        // Handle single IP addresses (add /32 if no mask specified)
        if (strpos($cidr, '/') === false) {
            $cidr .= '/32';
        }
        
        // Parse CIDR notation
        $parts = explode('/', $cidr);
        if (count($parts) !== 2) {
            return false;
        }
        
        $subnet = $parts[0];
        $mask = (int)$parts[1];
        
        // Validate subnet and mask
        if (!filter_var($subnet, FILTER_VALIDATE_IP) || $mask < 0 || $mask > 32) {
            return false;
        }
        
        // Convert IPs to long integers (handles both IPv4 and IPv6)
        $ipLong = $this->ip2long_safe($ip);
        $subnetLong = $this->ip2long_safe($subnet);
        if ($ipLong === false || $subnetLong === false) {
            return false;
        }
        
        // Calculate network mask
        $networkMask = (0xFFFFFFFF << (32 - $mask)) & 0xFFFFFFFF;
        
        // Check if IP is in the same network
        return ($ipLong & $networkMask) === ($subnetLong & $networkMask);
    }
    
    /**
     * Safe IP to long conversion that handles 32-bit systems
     * @param string $ip
     * @return int|false
     */
    private function ip2long_safe($ip)
    {
        $long = ip2long($ip);
        if ($long === false) {
            return false;
        }
        
        // Convert to unsigned 32-bit integer
        return $long & 0xFFFFFFFF;
    }

    /**
     * Generate a short UUID (cryptographically random, URL-safe).
     * @param int $bytes Number of random bytes (default 8 → 11 chars)
     * @return string
     */
    public function short_uuid(int $bytes = 8): string
    {
        $raw = random_bytes($bytes);
        $b64 = base64_encode($raw);
        return rtrim(strtr($b64, '+/', '-_'), '=');
    }

    function IP_is_allowed($acls) {
        if(!is_array($acls)) {
            $acls = [$acls];
        }
        // check if IP is allowed
        $allowed = false;
        foreach ($acls as $rule) {
            if($this->ip_in_cidr($_SERVER["REMOTE_ADDR"],$rule["ip"])) {
                $allowed = $rule["allow"];
                break;
            }
        }
        return $allowed;
    }

    
}
