$dirs = Get-ChildItem 'C:\Users\k\Documents\ofijan-backend\.git' -Recurse -Directory -Force
foreach ($d in $dirs) {
    try {
        $acl = Get-Acl $d.FullName
        $rule = New-Object System.Security.AccessControl.FileSystemAccessRule("DESKTOP-6B7L56O\k","FullControl","ContainerInherit,ObjectInherit","None","Allow")
        $acl.AddAccessRule($rule)
        Set-Acl $d.FullName $acl
        Write-Host "OK: $($d.FullName)"
    } catch {
        Write-Host "FAIL: $($d.FullName) - $_"
    }
}
Write-Host "Done"
