<div class="position-sticky sticky-top tmp-sticky-top w-100">
    <ul class="tab-navigation-button style-2 nav tab-smlg nav-pills" id="v-pills-tab"
        role="tablist">

        <li class="nav-item">
            <a class="nav-link tmp-nav <?php if ($requestTab == "about") echo "active"; ?>"
                href="home?tab=about">Về tôi </a>
        </li>


        <li class="nav-item">
            <a class="nav-link tmp-nav <?php if ($requestTab == "achievement") echo "active"; ?> "
                href="home?tab=achievement">Thành tích </a>
        </li>


        <li class="nav-item">
            <a class="nav-link tmp-nav  <?php if ($requestTab == "experience") echo "active"; ?>"
                href="home?tab=experience">Kinh nghiệm </a>
        </li>
        <li class="nav-item">
            <a class="nav-link tmp-nav <?php if ($requestTab == "product") echo "active"; ?>"
                href="home?tab=product">Sản phẩm </a>
        </li>


        <li class="nav-item">
            <div class="dropdown">
                <a
                    class=" nav-link tmp-nav dropdown-toggle <?php if (strstr($requestTab, "class")) echo "active"; ?>" id="v-pills-tool-tabs"
                    role="tab" aria-selected="true" type="button"
                    id="dropdownMenuButton2" data-bs-toggle="dropdown" aria-expanded="false">
                    Lớp học
                </a>
                <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton2">
                    <li><a class="dropdown-item " target="_blank"
                            href="https://meet.google.com/sba-xvdd-hgy"> Google Meet </a></li>
                   
                           
                 
                 
              
                </ul>
            </div>

        </li>
        <li class="nav-item  ">
            <div class="dropdown">
                <a
                    class=" nav-link tmp-nav dropdown-toggle <?php if (strstr($requestTab, "class")) echo "active"; ?>" id="v-pills-tool-tabs"
                    role="tab" aria-selected="true" type="button"
                    id="dropdownMenuButton3" data-bs-toggle="dropdown" aria-expanded="false">
                    Dịch vụ
                </a>
                <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton2">
                    <li><a class="dropdown-item " target="_blank"
                            href="storage/documents/TQ_ DS.xlsx">File</a></li>

                    <li> <a class="dropdown-item  " target="_blank"
                            href="examSubmit">Tải lên</a></li>
                </ul>
            </div>

        </li>



        <!-- <li class="nav-item ">
            <div class="dropdown">
                <a
                    class=" nav-link tmp-nav dropdown-toggle <?php if (strstr($requestTab, "tool")) echo "active"; ?>" id="v-pills-tool-tabs"
                    role="tab" aria-selected="true" type="button"
                    id="dropdownMenuButton1" data-bs-toggle="dropdown" aria-expanded="false">
                    Tool
                </a>
                <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton1">
                    <li><a class="dropdown-item <?php if ($requestTab == "tool_dowload_library") echo "bg-primary text-white"; ?> " id="v-pills-tool-tabs"
                            href="home?tab=tool_dowload_library"> Tải tài liệu
                            thư viện </a></li>
                    <li><a class="dropdown-item  <?php if ($requestTab == "tool_subtext_tool_jpa") echo "bg-primary text-white"; ?>"
                            href="home?tab=tool_subtext_tool_jpa">Trích hội thoại Sub </a></li>

                </ul>
            </div>

        </li> -->


    </ul>
</div>