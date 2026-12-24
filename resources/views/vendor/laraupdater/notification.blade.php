<!doctype html>
<html lang="{{ app()->getLocale() }}">

<head>
   <script src="{{ asset('assets/vendors/jquery/jquery.min.js') }}"></script>
    <style>
        /*.toast-header{
            background-color: #37a279!important;
            color: #ffffff!important;
        }

        .update_btn{
            background-color: #37a279;
            border-color: #37a279;
        }

        .update_btn:hover{
            background-color: #37a279;
            border-color: #37a279;
        }

        #update_description{
            color: #37a279;
        }

        .toast-body{
            background-color: #ffff;
        }

        #update_version{
            background-color: #107c53!important;
            color: #ffffff!important;
        }*/
        #update_notification{
            display:none !important;
        }
    </style>
</head>

<body>

<!--<div id="update_notification" class="toast" style="display:none; position: absolute; bottom: 10px; right: 10px;"></div>-->
    <div id="update_notification" class="toast" style="display:none; position: fixed; z-index: 5; bottom: 10px; right: 10px;">
        <div class="toast-header">
            <strong class="me-auto">
                {{-- {{__("laraupdater.Update_Available")}} --}}
                {{ __('update_available') }}
            </strong>
            <span id="update_version" class="badge rounded-pill bg-info text-dark"></span>
            <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
        </div>
        <div class="toast-body">
            <span id="update_description"></span>
            <hr>
            <button type="button" onclick="update();" class="btn btn-info btn-sm update_btn">
                <!--{trans('laraupdater.Update_Now')}}-->
                {{ __('update_now') }}
            </button>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            $.ajax({
                type: 'GET',
                url: 'updater.check',
                async: false,
                success: function(response) {
                    if(response != ''){
                        $('#update_version').text(response.version);
                        $('#update_description').html(response.description);
                        $('#update_notification').hide();
                    }
                }
            });

            $('.btn-close').click(function() {
                $('#update_notification').hide();
            });
        });

        function update() {
            $("#update_description").show();
            /*$(".update_btn").html('{{trans("laraupdater.Updating")}}');*/
            $(".update_btn").html(@json(__('updating')));
            $.ajax({
                type: 'GET',
                url: 'updater.update',
                success: function(response) {
                    if(response != ''){
                        /*$('#update_description').append(response);
                        $(".update_btn").html('{{trans("laraupdater.Updated")}}');
                        $(".update_btn").attr("onclick","");*/

                        $('#update_description').append(@json(__('congratulation_system_updated_successfully')));
                        $(".update_btn").hide();
                        setTimeout(()=>{
                            $('#update_notification').hide();
                        },2000);
                        setTimeout(() => {
                              window.location.href = window.baseUrl + '/system_updater?migrate=1';
                          }, 2000); 
                    }
                },
                error: function(response) {
                    if(response != ''){
                        /*$('#update_description').append(response);*/
                        /*$(".update_btn").html('{{trans("laraupdater.error_try_again")}}');*/
                        $('#update_description').append(@json(__('something_went_wrong_try_again')));
                        $(".update_btn").hide();
                        setTimeout(()=>{
                            $('#update_notification').hide();
                        },2000);
                    }
                }
            });
        }
    </script>
</body>
</html>
